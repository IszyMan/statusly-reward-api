<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use MaxMind\Db\Reader as MmdbReader;
use Symfony\Component\HttpFoundation\Response;

class AppActivityController extends Controller
{
    private const EDITOR_EVENTS = [
        'editor_opened',
        'editor_exported',
        'editor_saved',
        'editor_share_opened',
        'editor_repost_opened',
    ];

    private const REWARDS_EVENTS = [
        'rewards_opened',
        'rewards_campaign_joined',
        'rewards_redemption_response',
    ];

    public function store(Request $request): Response
    {
        $installationKey = $request->header('X-Statusly-Installation-Key');

        if (! is_string($installationKey)
            || preg_match('/\A[a-f0-9]{64}\z/', $installationKey) !== 1) {
            return response()->json([
                'message' => 'Invalid installation key.',
            ], 422);
        }

        $data = $request->validate([
            'event' => [
                'required',
                'string',
                Rule::in([
                    'app_opened',
                    'screen_viewed',
                    'status_saved',
                    ...self::EDITOR_EVENTS,
                    ...self::REWARDS_EVENTS,
                ]),
            ],
            'screen' => [
                'nullable',
                'string',
                'required_if:event,screen_viewed,status_saved',
                Rule::in([
                    'status_home',
                    'saved',
                    'settings',
                    'status_preview',
                    'video_editor',
                    'rewards',
                ]),
            ],
            'media_type' => [
                'nullable',
                'string',
                'required_if:event,status_saved',
                Rule::in(['image', 'video']),
            ],
            'occurred_at' => ['required', 'string', 'max:40', 'date'],
            'device_name' => ['nullable', 'string', 'max:80'],
            'device_model' => ['nullable', 'string', 'max:100'],
            'app_version' => ['nullable', 'string', 'max:32'],
        ]);

        $event = $data['event'];
        $installationHash = hash('sha256', $installationKey);
        $isEditorEvent = in_array($event, self::EDITOR_EVENTS, true);
        $isRewardsEvent = in_array($event, self::REWARDS_EVENTS, true);

        $screen = match (true) {
            $event === 'app_opened' => null,
            $isEditorEvent => 'video_editor',
            $isRewardsEvent => 'rewards',
            default => $data['screen'] ?? null,
        };

        $mediaType = match (true) {
            $isEditorEvent => 'video',
            $event === 'status_saved' => $data['media_type'],
            default => null,
        };

        $receivedAt = now()->utc();
        $occurredAt = Carbon::parse($data['occurred_at'])->utc();

        if ($occurredAt->lt($receivedAt->copy()->subDay())
            || $occurredAt->gt($receivedAt->copy()->addMinutes(5))) {
            $occurredAt = $receivedAt;
        }

        DB::table('app_activity_events')->insert([
            'installation_hash' => $installationHash,
            'event' => $event,
            'screen' => $screen,
            'media_type' => $mediaType,
            'occurred_at' => $occurredAt,
            'received_at' => $receivedAt,
        ]);

        if ($event === 'app_opened') {
            $profile = array_intersect_key($data, array_flip([
                'device_name',
                'device_model',
                'app_version',
            ]));

            $profile = array_filter(
                $profile,
                fn ($value) => is_string($value) && trim($value) !== '',
            );

            $profile += $this->lookupLocation($request->ip());

            if ($profile !== []) {
                DB::table('app_activity_installations')->upsert(
                    [['installation_hash' => $installationHash] + $profile],
                    ['installation_hash'],
                    array_keys($profile),
                );
            }
        }

        return response()->noContent();
    }

    private function lookupLocation(?string $ip): array
    {
        if ($ip === null || filter_var(
            $ip,
            FILTER_VALIDATE_IP,
            FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE
        ) === false) {
            return [];
        }

        $paths = [
            storage_path('app/geoip/dbip-city-lite.mmdb'),
            (string) config('reward_country.database_path'),
        ];

        foreach ($paths as $path) {
            if (! is_readable($path)) {
                continue;
            }

            try {
                $reader = new MmdbReader($path);

                try {
                    $record = $reader->get($ip);
                } finally {
                    $reader->close();
                }

                $country = $record['country']['names']['en']
                    ?? $record['country']['iso_code']
                    ?? null;

                if ($country !== null) {
                    return [
                        'country' => $country,
                        'city' => $record['city']['names']['en'] ?? null,
                    ];
                }
            } catch (\Exception $exception) {
                report($exception);
            }
        }

        return [];
    }
}