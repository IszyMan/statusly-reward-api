<?php

declare(strict_types=1);

use App\Http\Controllers\Api\RewardCampaignController;
use App\Services\RewardCampaignService;
use App\Services\RewardReferralService;
use App\Services\RewardSaveService;
use Illuminate\Contracts\Console\Kernel as ConsoleKernel;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$saveCode = $argv[1] ?? null;
$referralCode = $argv[2] ?? null;

if (
    $saveCode === null
    || $argc > 3
    || $saveCode === $referralCode
    || ($saveCode === '-' && $referralCode === null)
) {
    fwrite(STDERR, "Usage: php continuous-cycle-slot-test.php SAVE_CAMPAIGN_CODE [REFERRAL_CAMPAIGN_CODE]\n");
    fwrite(STDERR, "Use - for the save argument when running a referral-only test.\n");
    exit(1);
}

require __DIR__ . '/vendor/autoload.php';
$app = require __DIR__ . '/bootstrap/app.php';
$app->make(ConsoleKernel::class)->bootstrap();

$db = DB::connection();
$kernel = $app->make(HttpKernel::class);
$campaigns = $app->make(RewardCampaignService::class);
$enrolments = $app->make(RewardCampaignController::class);
$saves = $app->make(RewardSaveService::class);
$referrals = $app->make(RewardReferralService::class);

$check = static function (bool $ok, string $message): void {
    if (!$ok) {
        throw new RuntimeException($message);
    }
};

$request = static function (
    string $method,
    string $path,
    array $data = [],
    ?string $token = null
) use ($kernel): array {
    $headers = [
        'HTTP_ACCEPT' => 'application/json',
        'CONTENT_TYPE' => 'application/json',
    ];

    if ($token !== null) {
        $headers['HTTP_AUTHORIZATION'] = 'Bearer ' . $token;
    }

    $response = $kernel->handle(Request::create(
        $path,
        $method,
        [],
        [],
        [],
        $headers,
        json_encode($data, JSON_THROW_ON_ERROR)
    ));

    $body = json_decode((string) $response->getContent(), true);

    if (!$response->isSuccessful() || !is_array($body)) {
        throw new RuntimeException(
            $path . ' returned HTTP ' . $response->getStatusCode()
            . ': ' . ($body['message'] ?? 'Expected a JSON response.')
        );
    }

    return $body;
};

$register = static function () use ($request, $db, $check): object {
    $registration = $request('POST', '/api/rewards/devices/register', [
        'android_id' => bin2hex(random_bytes(8)),
    ]);

    $token = $registration['token'] ?? null;

    $check(
        is_string($token) && $token !== '',
        'Registration did not return a token.'
    );

    $profile = $request('GET', '/api/rewards/device', [], $token);
    $code = $profile['device']['referral_code'] ?? null;

    $check(
        is_string($code) && $code !== '',
        'The device profile did not return a referral code.'
    );

    $device = $db->table('reward_devices')
        ->where('referral_code', $code)
        ->first(['id', 'referral_code']);

    $check($device !== null, 'The registered test device could not be found.');

    return $device;
};

$fixture = static function (string $code, string $type) use ($db, $check): array {
    $campaign = $db->table('reward_campaigns')
        ->where('code', $code)
        ->where('environment', config('rewards.environment'))
        ->lockForUpdate()
        ->first();

    $check(
        $campaign !== null,
        "Campaign {$code} was not found in the current rewards environment."
    );

    $check(
        $campaign->status === 'active',
        "Campaign {$code} must be active for enrolment."
    );

    $tasks = $db->table('reward_campaign_tasks')
        ->where('reward_campaign_id', $campaign->id)
        ->get();

    $check(
        $tasks->count() === 1,
        "Campaign {$code} must have exactly one task for this test."
    );

    $task = $tasks->first();

    $check($task->type === $type, "Campaign {$code} is not a {$type} campaign.");

    $check(
        $task->frequency_days !== null && (int) $task->frequency_days === 0,
        "Campaign {$code} is not set to Continuously."
    );

    $check(
        (int) $task->target_count > 0,
        "Campaign {$code} needs a positive target."
    );

    $check(
        (int) $campaign->budget_kobo - (int) $campaign->allocated_budget_kobo
            >= 2 * (int) $task->max_reward_cost_kobo,
        "Campaign {$code} needs unallocated budget for two rewards."
    );

    // The temporary slot rolls back with the rest of the test.
    if ((int) $campaign->enrolled_count >= (int) $campaign->participant_limit) {
        $db->table('reward_campaigns')
            ->where('id', $campaign->id)
            ->update([
                'participant_limit' => (int) $campaign->enrolled_count + 1,
            ]);

        printf("Temporarily opened one test slot in %s.\n", $code);
    }

    return [$campaign, $task];
};

$event = static function (object $task): array {
    return [
        'content_hash' => bin2hex(random_bytes(32)),
        'media_type' => $task->media_type === 'all' ? 'images' : $task->media_type,
        'source' => $task->source === 'all' ? 'whatsapp' : $task->source,
        'size_bytes' => 1024,
    ];
};

$cycle = static fn (int $progressId, int $number) => $db
    ->table('reward_task_cycles')
    ->where('reward_task_progress_id', $progressId)
    ->where('cycle_number', $number)
    ->first();

$earnings = static fn (int $progressId) => $db
    ->table('reward_entitlements')
    ->where('reward_task_progress_id', $progressId)
    ->orderBy('cycle_number')
    ->pluck('cycle_number')
    ->map(static fn ($number) => (int) $number)
    ->all();

$assertReady = static function (
    object $campaign,
    object $device,
    int $progressId,
    int $target
) use ($cycle, $earnings, $check, $enrolments): void {
    $first = $cycle($progressId, 1);
    $next = $cycle($progressId, 2);

    $check(
        $first !== null && $first->completed_at !== null,
        'Cycle 1 did not complete.'
    );

    $check(
        $next !== null
            && $next->next_available_at === $first->completed_at
            && (int) $next->progress_count === 0,
        'Cycle 2 did not open at the completion time with zero progress.'
    );

    $check(
        $earnings($progressId) === [1],
        'Expected exactly one reward after cycle 1.'
    );

    $request = Request::create('/api/rewards/enrolments', 'GET');
    $request->attributes->set('reward_device', $device);

    $response = $enrolments->enrolments($request)->getData(true);

    $enrolment = collect($response['enrolments'] ?? [])
        ->firstWhere('campaign_code', $campaign->code);

    $task = collect($enrolment['tasks'] ?? [])
        ->firstWhere('progress_id', $progressId);

    $check(
        $task !== null
            && ($task['is_recurring'] ?? false) === true
            && (int) ($task['cycle_number'] ?? 0) === 2
            && ($task['cycle_status'] ?? null) === 'available'
            && (int) ($task['cycle_progress_count'] ?? -1) === 0,
        "The enrolments API did not report cycle 2 as available at 0 of {$target}."
    );

    printf(
        "  Cycle 2 available at %s with 0 of %d progress.\n",
        $next->next_available_at,
        $target
    );
};

$assertComplete = static function (
    int $progressId,
    int $target
) use ($cycle, $earnings, $check): void {
    $second = $cycle($progressId, 2);

    $check(
        $second !== null
            && $second->completed_at !== null
            && (int) $second->progress_count === $target,
        'Cycle 2 did not complete on reaching its target.'
    );

    $check(
        $earnings($progressId) === [1, 2],
        'Expected one earned reward in each of cycles 1 and 2.'
    );
};

$level = $db->transactionLevel();
$exitCode = 0;

try {
    $db->beginTransaction();

    $saveFixture = $saveCode !== '-'
        ? $fixture($saveCode, 'save_media')
        : null;

    $referralFixture = $referralCode !== null && $referralCode !== '-'
        ? $fixture($referralCode, 'referrals')
        : null;

    if ($saveFixture !== null) {
        [$saveCampaign, $saveTask] = $saveFixture;
        $saveTarget = (int) $saveTask->target_count;
        $saver = $register();

        $saveJoin = $campaigns->join($saveCampaign->code, (int) $saver->id);

        $saveProgressId = (int) $db->table('reward_task_progress')
            ->where('reward_participant_id', $saveJoin['participant_id'])
            ->where('reward_campaign_task_id', $saveTask->id)
            ->value('id');

        $check($saveProgressId > 0, 'Save task progress could not be found.');

        echo "Saves\n";

        $firstSave = $event($saveTask);
        $saves->record((int) $saver->id, $firstSave);

        for ($index = 1; $index < $saveTarget; $index++) {
            $saves->record((int) $saver->id, $event($saveTask));
        }

        $assertReady($saveCampaign, $saver, $saveProgressId, $saveTarget);

        $duplicate = $saves->record((int) $saver->id, $firstSave);

        $check(
            ($duplicate['duplicate'] ?? false) === true
                && (int) $cycle($saveProgressId, 2)->progress_count === 0
                && $earnings($saveProgressId) === [1],
            'Retrying the first save changed cycle 2 progress or rewards.'
        );

        for ($index = 0; $index < $saveTarget; $index++) {
            $saves->record((int) $saver->id, $event($saveTask));
        }

        $assertComplete($saveProgressId, $saveTarget);

        printf(
            "  PASS: %d distinct saves earned two cycles. The duplicate earned nothing.\n",
            2 * $saveTarget
        );
    }

    if ($referralFixture !== null) {
        [$referralCampaign, $referralTask] = $referralFixture;
        $referralTarget = (int) $referralTask->target_count;
        $inviter = $register();

        $referralJoin = $campaigns->join(
            $referralCampaign->code,
            (int) $inviter->id
        );

        $referralProgressId = (int) $db->table('reward_task_progress')
            ->where('reward_participant_id', $referralJoin['participant_id'])
            ->where('reward_campaign_task_id', $referralTask->id)
            ->value('id');

        $check(
            $referralProgressId > 0,
            'Referral task progress could not be found.'
        );

        $rules = json_decode(
            $referralTask->qualification_rules ?? '{}',
            true,
            512,
            JSON_THROW_ON_ERROR
        );

        $requiredSaves = (int) ($rules['required_unique_saves'] ?? 0);

        $check(
            $requiredSaves > 0,
            'The referral task needs a positive required save count.'
        );

        echo "Referrals\n";

        for ($number = 1; $number <= 2 * $referralTarget; $number++) {
            $cycleNumber = $number <= $referralTarget ? 1 : 2;
            $invitee = $register();

            $referrals->claim((int) $invitee->id, $inviter->referral_code);

            $referralId = (int) $db->table('reward_referrals')
                ->where('invited_device_id', $invitee->id)
                ->where('inviter_device_id', $inviter->id)
                ->value('id');

            $check(
                $referralId > 0,
                'The invited test device has no referral record.'
            );

            for ($save = 0; $save < $requiredSaves; $save++) {
                $saves->record((int) $invitee->id, $event($referralTask));
            }

            $referrals->qualify((int) $invitee->id);

            $credits = static fn () => $db->table('reward_referral_credits')
                ->where('reward_referral_id', $referralId)
                ->get(['reward_task_progress_id', 'reward_task_cycle_id']);

            $credit = $credits();
            $creditedCycle = $cycle($referralProgressId, $cycleNumber);

            $check(
                $credit->count() === 1
                    && $creditedCycle !== null
                    && (int) $credit->first()->reward_task_progress_id === $referralProgressId
                    && (int) $credit->first()->reward_task_cycle_id === (int) $creditedCycle->id,
                "Invitee {$number} did not credit exactly the expected cycle."
            );

            $referrals->qualify((int) $invitee->id);

            $check(
                $credits()->count() === 1,
                "Retrying invitee {$number} added a credit."
            );

            if ($number === $referralTarget) {
                $assertReady(
                    $referralCampaign,
                    $inviter,
                    $referralProgressId,
                    $referralTarget
                );
            }
        }

        $assertComplete($referralProgressId, $referralTarget);

        printf(
            "  PASS: %d distinct invitees earned two cycles. Retries added zero credits.\n",
            2 * $referralTarget
        );
    }
} catch (Throwable $error) {
    fwrite(STDERR, 'Test stopped: ' . $error->getMessage() . PHP_EOL);
    $exitCode = 1;
} finally {
    if ($db->transactionLevel() > $level) {
        $db->rollBack($level);
        echo "Test database transaction rolled back.\n";
    }
}

exit($exitCode);