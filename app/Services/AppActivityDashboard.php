<?php

namespace App\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class AppActivityDashboard
{
    public function build(int $days): array
    {
        $today = Carbon::today('Africa/Lagos');
        $start = $today->copy()->subDays($days - 1);
        $end = $today->copy()->addDay();

        $events = DB::table('app_activity_events')
            ->where('occurred_at', '>=', $start->copy()->utc())
            ->where('occurred_at', '<', $end->copy()->utc());

        $totals = (clone $events)
            ->selectRaw('COUNT(*) AS total_events')
            ->selectRaw('COUNT(DISTINCT installation_hash) AS active_installations')
            ->selectRaw(
                'COUNT(CASE WHEN event = ? THEN 1 END) AS statuses_saved',
                ['status_saved'],
            )
            ->selectRaw(
                'COUNT(CASE WHEN event = ? THEN 1 END) AS editor_exports',
                ['editor_exported'],
            )
            ->first();

        // Activity timestamps are stored in UTC. Lagos is UTC+1.
        $localDate = "DATE(CONVERT_TZ(occurred_at, '+00:00', '+01:00'))";

        $activeByDay = (clone $events)
            ->selectRaw("$localDate AS activity_date")
            ->selectRaw('COUNT(DISTINCT installation_hash) AS installations')
            ->groupByRaw($localDate)
            ->get()
            ->pluck('installations', 'activity_date');

        $daily = [];

        for ($date = $start->copy(); $date->lt($end); $date->addDay()) {
            $daily[] = [
                'label' => $date->format('j M'),
                'count' => (int) $activeByDay->get($date->toDateString(), 0),
            ];
        }

        $counts = (clone $events)
            ->select('event', 'screen')
            ->selectRaw('COUNT(*) AS total')
            ->groupBy('event', 'screen')
            ->get();

        $screenViews = $counts
            ->where('event', 'screen_viewed')
            ->pluck('total', 'screen');

        $eventCounts = $counts->groupBy('event')->map(
            fn ($rows) => (int) $rows->sum('total'),
        );
        
        $activeInstallationHashes = (clone $events)
            ->select('installation_hash')
            ->distinct();
        
        $locations = DB::table('app_activity_installations')
            ->whereIn('installation_hash', $activeInstallationHashes)
            ->whereNotNull('country')
            ->where('country', '<>', '');
        
        $countries = (clone $locations)
            ->select('country')
            ->selectRaw('COUNT(*) AS total')
            ->groupBy('country')
            ->orderByDesc('total')
            ->orderBy('country')
            ->limit(5)
            ->get()
            ->mapWithKeys(fn ($row) => [$row->country => (int) $row->total])
            ->all();
        
        $cities = (clone $locations)
            ->whereNotNull('city')
            ->where('city', '<>', '')
            ->select('city', 'country')
            ->selectRaw('COUNT(*) AS total')
            ->groupBy('city', 'country')
            ->orderByDesc('total')
            ->orderBy('city')
            ->orderBy('country')
            ->limit(5)
            ->get()
            ->mapWithKeys(fn ($row) => [
                $row->city.', '.$row->country => (int) $row->total,
            ])
            ->all();

        return [
            'days' => $days,
            'totals' => [
                'Active installations' => (int) $totals->active_installations,
                'Activity events' => (int) $totals->total_events,
                'Statuses saved' => (int) $totals->statuses_saved,
                'Editor exports' => (int) $totals->editor_exports,
            ],
            'daily' => $daily,
            'daily_max' => max(1, max(array_column($daily, 'count'))),
            'countries' => $countries,
            'cities' => $cities,
            'screens' => [
                'Statuses' => (int) $screenViews->get('status_home', 0),
                'Saved' => (int) $screenViews->get('saved', 0),
                'Settings' => (int) $screenViews->get('settings', 0),
                'Video Editor' => $eventCounts->get('editor_opened', 0),
                'Rewards' => $eventCounts->get('rewards_opened', 0),
            ],
            'editor' => [
                'Editor opened' => $eventCounts->get('editor_opened', 0),
                'Video exported' => $eventCounts->get('editor_exported', 0),
                'Edited copy saved' => $eventCounts->get('editor_saved', 0),
                'Share opened' => $eventCounts->get('editor_share_opened', 0),
                'WhatsApp repost opened' => $eventCounts->get('editor_repost_opened', 0),
            ],
        ];
    }
}