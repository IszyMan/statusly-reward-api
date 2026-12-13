<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

class RewardRedemptionService
{
    public function __construct(
        private VtpassService $vtpass,
        private MobileDataMartService $mobileDataMart
    ) {
    }

    public function redeem(
        int $deviceId,
        string $rewardId,
        string $network,
        string $phone
    ): array {
        app(RewardRuntimeService::class)->assertAvailable();

        $reward = $this->ownedReward($deviceId, $rewardId);
        $existing = $this->redemptionFor($reward->id);

        if ($existing) {
            return $this->repeatRedemption($existing, $network, $phone);
        }

        if ($reward->status !== 'earned') {
            $this->invalid('This reward is not available for redemption.');
        }

        $offers = json_decode(
            $reward->bundle_snapshot,
            true,
            512,
            JSON_THROW_ON_ERROR
        );

        $offer = collect($offers)->firstWhere('network', $network);

        if (! $offer) {
            $this->invalid('This reward does not support that network.');
        }

        $provider = $offer['provider'] ?? 'vtpass';
        $ceiling = (int) $reward->max_cost_kobo;

        $price = match ($provider) {
            'vtpass' => $this->vtpassQuote($network, $offer, $ceiling),
            'mobile_data_mart' => $this->mobileDataMartQuote(
                $network,
                $offer,
                $ceiling
            ),
            default => $this->invalid('This reward uses an unsupported provider.'),
        };

        $prepared = DB::transaction(function () use (
            $deviceId,
            $rewardId,
            $network,
            $phone,
            $offer,
            $provider,
            $price
        ) {
            $device = DB::table('reward_devices')
                ->where('id', $deviceId)
                ->lockForUpdate()
                ->first();

            abort_unless($device, 401, 'Device unavailable.');
            abort_if($device->blocked_at !== null, 403, 'Rewards unavailable.');

            $reward = $this->ownedReward($deviceId, $rewardId);

            $lockedReward = DB::table('reward_entitlements')
                ->where('id', $reward->id)
                ->lockForUpdate()
                ->first();

            $existing = $this->redemptionFor($reward->id);

            if ($existing) {
                return ['redemption' => $existing, 'submit' => false];
            }

            if ($lockedReward->status !== 'earned') {
                $this->invalid('This reward is not available for redemption.');
            }

            $now = now();
            $this->reservePhone($deviceId, $network, $phone, $now);

            $requestId = CarbonImmutable::now('Africa/Lagos')
                ->format('YmdHi')
                .bin2hex(random_bytes(10));

            $id = DB::table('reward_redemptions')->insertGetId([
                'reward_entitlement_id' => $reward->id,
                'environment' => config('rewards.environment'),
                'provider' => $provider,
                'request_id' => $requestId,
                'network' => $network,
                'phone' => $phone,
                'bundle_snapshot' => json_encode($offer, JSON_THROW_ON_ERROR),
                'quoted_price_kobo' => $price,
                'status' => 'submitting',
                'message' => 'Submitting the reward.',
                'submitted_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            DB::table('reward_entitlements')
                ->where('id', $reward->id)
                ->update([
                    'status' => 'processing',
                    'updated_at' => $now,
                ]);

            return [
                'redemption' => DB::table('reward_redemptions')->find($id),
                'submit' => true,
            ];
        }, 3);

        $redemption = $prepared['redemption'];

        if (! $prepared['submit']) {
            return $this->repeatRedemption($redemption, $network, $phone);
        }

        // Only the request that created the redemption submits the purchase.
        try {
            $response = match ($redemption->provider) {
                'mobile_data_mart' => $this->mobileDataMart->purchaseData(
                    $offer['variation_code'],
                    $redemption->phone,
                    $redemption->request_id
                ),
                'vtpass' => $this->vtpass->purchaseData([
                    'request_id' => $redemption->request_id,
                    'serviceID' => $offer['service_id'],
                    'billersCode' => $redemption->phone,
                    'variation_code' => $offer['variation_code'],
                    'phone' => $redemption->phone,
                ]),
                default => throw new RuntimeException('Unsupported reward provider.'),
            };

            $this->applyResponse($redemption->id, $response);
        } catch (Throwable) {
            $this->markUncertain($redemption->id);
        }

        return $this->result(
            DB::table('reward_redemptions')->find($redemption->id) ?? $redemption
        );
    }

    public function check(int $deviceId, string $rewardId): array
    {
        app(RewardRuntimeService::class)->assertAvailable();

        $reward = $this->ownedReward($deviceId, $rewardId);
        $redemption = $this->redemptionFor($reward->id);

        abort_unless($redemption, 404, 'No redemption exists for this reward.');

        $this->assertRedemptionEnvironment($redemption);

        if ($redemption->status === 'delivered') {
            return $this->result($redemption);
        }

        // A purchase timeout can leave an order without a saved provider ID.
        // Keep the original request ID so the order can be reconciled.
        if (
            $redemption->provider === 'mobile_data_mart'
            && ! $redemption->provider_order_id
        ) {
            return $this->result($redemption);
        }

        try {
            $response = match ($redemption->provider) {
                'mobile_data_mart' => $this->mobileDataMart->order(
                    $redemption->provider_order_id
                ),
                'vtpass' => $this->vtpass->requery($redemption->request_id),
                default => throw new RuntimeException('Unsupported reward provider.'),
            };

            $this->applyResponse($redemption->id, $response);
        } catch (Throwable) {
            $this->markUncertain($redemption->id);
        }

        return $this->result(
            DB::table('reward_redemptions')->find($redemption->id) ?? $redemption
        );
    }
    
    public function retryMobileDataMartOrder(
        string $rewardId,
        string $expectedRequestId,
        string $adminId
    ): void {
        app(RewardRuntimeService::class)->assertAvailable();
    
        $reward = DB::table('reward_entitlements')
            ->where('public_id', $rewardId)
            ->first();
    
        abort_unless($reward, 404);
    
        $original = $this->redemptionFor($reward->id);
    
        if (! $original
            || $original->request_id !== $expectedRequestId
            || $original->provider !== 'mobile_data_mart'
            || $original->environment !== 'live'
            || config('rewards.environment') !== 'live'
            || $reward->status !== 'review'
            || $reward->delivered_at !== null
            || $original->status !== 'review'
            || $original->delivered_at !== null
            || ! in_array($original->provider_status, ['failed', 'refunded'], true)
            || ! $original->provider_order_id) {
            $this->invalid('This attempt is no longer eligible for Buy again.');
        }
    
        try {
            $order = $this->mobileDataMart->order($original->provider_order_id);
        } catch (Throwable) {
            $this->invalid('Mobile Data Mart could not verify the original order.');
        }
    
        $providerStatus = $order['status'] ?? null;
        $clientReference = $order['clientReference'] ?? null;
    
        if (($order['id'] ?? null) !== $original->provider_order_id
            || ($clientReference !== null && $clientReference !== $original->request_id)
            || ! in_array($providerStatus, ['failed', 'refunded'], true)
            || ! array_key_exists('fulfilledAt', $order)
            || $order['fulfilledAt'] !== null
            || ($order['amountKobo'] ?? null) !== (int) $original->quoted_price_kobo
            || ($order['network'] ?? null) !== $original->network
            || ! $this->sameMobileDataMartPhone(
                $order['recipientPhone'] ?? null,
                $original->phone
            )) {
            $this->invalid(
                'The original order could not be confirmed as an undelivered matching order.'
            );
        }
    
        $offer = json_decode(
            $original->bundle_snapshot,
            true,
            512,
            JSON_THROW_ON_ERROR
        );
    
        if (! is_array($offer)
            || empty($offer['variation_code'])
            || ! isset($offer['listed_price_kobo'], $offer['bundle_name'])) {
            $this->invalid('The original listing details are missing.');
        }
    
        $price = $this->mobileDataMartQuote(
            $original->network,
            $offer,
            (int) $reward->max_cost_kobo
        );
    
        if ($price !== (int) $original->quoted_price_kobo) {
            $this->invalid('The current quote differs from the original amount.');
        }
    
        $requestId = CarbonImmutable::now('Africa/Lagos')
            ->format('YmdHi')
            .bin2hex(random_bytes(10));
    
        $id = DB::transaction(function () use (
            $reward,
            $original,
            $expectedRequestId,
            $requestId,
            $providerStatus,
            $price,
            $adminId
        ) {
            $current = DB::table('reward_redemptions')
                ->where('id', $original->id)
                ->lockForUpdate()
                ->first();
    
            $entitlement = DB::table('reward_entitlements')
                ->where('id', $reward->id)
                ->lockForUpdate()
                ->first();
    
            if (! $current
                || ! $entitlement
                || $current->request_id !== $expectedRequestId
                || $current->provider_order_id !== $original->provider_order_id
                || $current->status !== 'review'
                || $entitlement->status !== 'review'
                || $entitlement->delivered_at !== null
                || $current->delivered_at !== null
                || ! in_array($current->provider_status, ['failed', 'refunded'], true)
                || $current->phone !== $original->phone
                || $current->network !== $original->network
                || $current->bundle_snapshot !== $original->bundle_snapshot
                || $price > (int) $entitlement->max_cost_kobo) {
                $this->invalid('This order changed. Reload the order before trying again.');
            }
    
            $now = now();
    
            DB::table('reward_order_history')->insert([
                'reward_entitlement_id' => $entitlement->id,
                'request_id' => $current->request_id,
                'provider_order_id' => $current->provider_order_id,
                'provider_status' => $providerStatus,
                'quoted_price_kobo' => $current->quoted_price_kobo,
                'submitted_at' => $current->submitted_at,
                'created_at' => $now,
                'updated_at' => $now,
                'replaced_by' => $adminId,
                'original_redemption' => json_encode($current, JSON_THROW_ON_ERROR),
            ]);
    
            DB::table('reward_redemptions')
                ->where('id', $current->id)
                ->delete();
    
            $id = DB::table('reward_redemptions')->insertGetId([
                'reward_entitlement_id' => $entitlement->id,
                'environment' => $current->environment,
                'provider' => $current->provider,
                'request_id' => $requestId,
                'network' => $current->network,
                'phone' => $current->phone,
                'bundle_snapshot' => $current->bundle_snapshot,
                'quoted_price_kobo' => $price,
                'status' => 'submitting',
                'submitted_at' => $now,
                'message' => 'Replacement order is being submitted.',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
    
            DB::table('reward_entitlements')
                ->where('id', $entitlement->id)
                ->update([
                    'status' => 'processing',
                    'updated_at' => $now,
                ]);
    
            return $id;
        }, 3);
    
        try {
            $response = $this->mobileDataMart->purchaseData(
                (string) $offer['variation_code'],
                $original->phone,
                $requestId
            );
    
            $this->applyResponse($id, $response);
        } catch (Throwable) {
            $this->markUncertain($id);
        }
    }

    private function vtpassQuote(string $network, array $offer, int $ceiling): int
    {
        abort_unless(
            $this->vtpass->environment() === config('rewards.environment'),
            503,
            'VTPass is unavailable in this rewards environment.'
        );

        $matches = collect($this->vtpass->variations($network))
            ->filter(fn ($plan) => is_array($plan)
                && ($plan['variation_code'] ?? null) === $offer['variation_code'])
            ->values();

        if ($matches->count() !== 1) {
            $this->invalid('The selected bundle needs administrator review.');
        }

        $plan = $matches->first();
        $price = $this->money($plan['variation_amount'] ?? null);

        if (
            $price === null
            || $price < 1
            || $price > $ceiling
            || $price !== (int) $offer['listed_price_kobo']
            || trim((string) ($plan['name'] ?? '')) !== trim($offer['bundle_name'])
            || strtolower((string) ($plan['fixedPrice'] ?? '')) !== 'yes'
        ) {
            $this->invalid(
                'This bundle has changed or is not a fixed-price offer. '
                .'No purchase was made. Administrator review is needed.'
            );
        }

        return $price;
    }

    private function mobileDataMartQuote(
        string $network,
        array $offer,
        int $ceiling
    ): int {
        abort_unless(
            app(RewardRuntimeService::class)->mobileDataMartPurchasesAvailable(),
            503,
            'Live Mobile Data Mart redemption is unavailable.'
        );

        $cursor = null;
        $seenCursors = [];
        $listing = null;

        do {
            $page = $this->mobileDataMart->listings($network, $cursor);

            foreach ($page['listings'] as $candidate) {
                if (
                    ! is_array($candidate)
                    || ($candidate['network'] ?? null) !== $network
                    || ($candidate['id'] ?? null) !== $offer['variation_code']
                ) {
                    continue;
                }

                if ($listing !== null) {
                    $this->invalid('The selected bundle needs administrator review.');
                }

                $listing = $candidate;
            }

            $cursor = $page['nextCursor'];

            if ($cursor !== null) {
                if (
                    ! is_string($cursor)
                    || $cursor === ''
                    || isset($seenCursors[$cursor])
                ) {
                    $this->invalid('The bundle catalogue could not be verified.');
                }

                $seenCursors[$cursor] = true;
            }
        } while ($cursor !== null);

        $price = $listing['priceKobo'] ?? null;
        $validity = $listing['validityDays'] ?? null;
        $savedValidity = trim((string) ($offer['validity_label'] ?? ''));

        if (
            ! is_int($price)
            || $price < 1
            || $price > $ceiling
            || $price !== (int) $offer['listed_price_kobo']
            || trim((string) ($listing['planName'] ?? '')) !== trim($offer['bundle_name'])
            || (
                is_int($validity)
                && $validity > 0
                && $savedValidity !== ''
                && strcasecmp(
                    $savedValidity,
                    $validity.($validity === 1 ? ' Day' : ' Days')
                ) !== 0
            )
        ) {
            $this->invalid(
                'This bundle has changed or is unavailable. No purchase was made.'
            );
        }

        return $price;
    }

    private function applyResponse(int $id, array $response): void
    {
        DB::transaction(function () use ($id, $response) {
            $redemption = DB::table('reward_redemptions')
                ->where('id', $id)
                ->lockForUpdate()
                ->first();

            if (! $redemption || $redemption->status === 'delivered') {
                return;
            }

            $outcome = match ($redemption->provider) {
                'mobile_data_mart' => $this->mobileDataMartOutcome($redemption, $response),
                'vtpass' => $this->vtpassOutcome($redemption, $response),
                default => throw new RuntimeException('Unsupported reward provider.'),
            };

            $status = $outcome['status'];
            $delivered = $status === 'delivered';
            $now = now();

            $message = match ($status) {
                'delivered' => 'Data reward delivered.',
                'review' => 'This transaction needs administrator review.',
                default => 'Awaiting confirmation. Check the existing transaction.',
            };

            DB::table('reward_redemptions')
                ->where('id', $id)
                ->update([
                    'status' => $status,
                    'provider_code' => substr($outcome['code'], 0, 20),
                    'provider_status' => substr($outcome['providerStatus'], 0, 40),
                    'provider_transaction_id' => $outcome['transactionId'],
                    'provider_order_id' => $outcome['orderId']
                        ?? $redemption->provider_order_id,
                    'message' => $message,
                    'checked_at' => $now,
                    'delivered_at' => $delivered ? $now : null,
                    'updated_at' => $now,
                ]);

            DB::table('reward_entitlements')
                ->where('id', $redemption->reward_entitlement_id)
                ->update([
                    'status' => match ($status) {
                        'delivered' => 'delivered',
                        'review' => 'review',
                        default => 'processing',
                    },
                    'delivered_at' => $delivered ? $now : null,
                    'updated_at' => $now,
                ]);

            if ($delivered) {
                $this->bindPhoneReservation($redemption, $now);
            }
        }, 3);
    }

    private function vtpassOutcome(object $redemption, array $response): array
    {
        $transaction = data_get($response, 'content.transactions', []);
        $transaction = is_array($transaction) ? $transaction : [];

        $code = (string) ($response['code'] ?? '');
        $providerStatus = strtolower((string) ($transaction['status'] ?? ''));
        $transactionId = (string) ($transaction['transactionId'] ?? '');
        $providerAmount = $this->money($transaction['unit_price'] ?? null);

        $delivered = in_array($code, ['000', '001'], true)
            && $providerStatus === 'delivered'
            && (string) ($response['requestId'] ?? '') === $redemption->request_id
            && (string) ($transaction['unique_element'] ?? '') === $redemption->phone
            && $providerAmount === (int) $redemption->quoted_price_kobo
            && $transactionId !== ''
            && strlen($transactionId) <= 120;

        $reviewCodes = [
            '010', '011', '012', '013', '016', '017', '018', '019',
            '020', '021', '022', '023', '024', '025', '026', '027',
            '028', '031', '032', '034', '035', '040', '085', '087',
            '091',
        ];

        $status = match (true) {
            $delivered => 'delivered',
            in_array($code, $reviewCodes, true) => 'review',
            in_array($providerStatus, ['failed', 'delivered'], true) => 'review',
            default => 'pending',
        };

        return [
            'status' => $status,
            'code' => $code,
            'providerStatus' => $providerStatus,
            'transactionId' => $delivered ? $transactionId : null,
        ];
    }

    private function mobileDataMartOutcome(object $redemption, array $order): array
    {
        $savedOrderId = $redemption->provider_order_id;
        $orderId = $order['id'] ?? null;
        $clientReference = $order['clientReference'] ?? null;
        $providerStatus = strtolower((string) ($order['status'] ?? ''));

        $matchesReference = $savedOrderId === null
            ? ($clientReference ?? $order['reference'] ?? null) === $redemption->request_id
            : ($clientReference === null || $clientReference === $redemption->request_id);

        $matchesOrder = is_string($orderId)
            && $orderId !== ''
            && strlen($orderId) <= 120
            && ($savedOrderId === null || $orderId === $savedOrderId)
            && $matchesReference;

        $matchesDestination = $this->sameMobileDataMartPhone(
            $order['recipientPhone'] ?? null,
            $redemption->phone
        ) && ($order['network'] ?? null) === $redemption->network;

        $matchesAmount = ($order['amountKobo'] ?? null)
            === (int) $redemption->quoted_price_kobo;

        $status = match (true) {
            ! $matchesOrder, ! $matchesDestination, ! $matchesAmount => 'review',
            $providerStatus === 'fulfilled' => 'delivered',
            in_array($providerStatus, ['failed', 'refunded', 'cancelled'], true) => 'review',
            $redemption->status === 'review' => 'review',
            default => 'pending',
        };

        return [
            'status' => $status,
            'code' => '',
            'providerStatus' => $providerStatus,
            'transactionId' => null,
            'orderId' => $matchesOrder && $matchesDestination ? $orderId : $savedOrderId,
        ];
    }

    private function sameMobileDataMartPhone(mixed $actual, string $expected): bool
    {
        if (! is_string($actual)) {
            return false;
        }

        $actual = trim($actual);

        if (preg_match('/^\+?234([0-9]{10})$/', $actual, $matches)) {
            $actual = '0'.$matches[1];
        }

        return $actual === $expected;
    }

    private function reservePhone(
        int $deviceId,
        string $network,
        string $phone,
        \DateTimeInterface $now
    ): void {
        $phoneHash = $this->phoneHash($phone);

        try {
            DB::table('reward_device_phone_numbers')->insert([
                'reward_device_id' => $deviceId,
                'phone_hash' => $phoneHash,
                'network' => $network,
                'phone_last4' => substr($phone, -4),
                'bound_at' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        } catch (QueryException $exception) {
            // MySQL and MariaDB report a duplicate key as error 1062.
            if ((int) ($exception->errorInfo[1] ?? 0) !== 1062) {
                throw $exception;
            }

            $owner = DB::table('reward_device_phone_numbers')
                ->where('phone_hash', $phoneHash)
                ->lockForUpdate()
                ->first();

            if (! $owner) {
                throw $exception;
            }

            abort_if(
                (int) $owner->reward_device_id !== $deviceId,
                409,
                'This phone number is already assigned to another device.'
            );

            abort_if(
                $owner->network !== $network,
                409,
                'This phone number is already registered to a different network.'
            );
        }
    }

    private function bindPhoneReservation(
        object $redemption,
        \DateTimeInterface $now
    ): void {
        $ownerDeviceId = DB::table('reward_entitlements as e')
            ->join('reward_task_progress as p', 'p.id', '=', 'e.reward_task_progress_id')
            ->join('reward_participants as rp', 'rp.id', '=', 'p.reward_participant_id')
            ->where('e.id', $redemption->reward_entitlement_id)
            ->value('rp.reward_device_id');

        $phoneHash = $this->phoneHash($redemption->phone);

        $reservation = DB::table('reward_device_phone_numbers')
            ->where('phone_hash', $phoneHash)
            ->lockForUpdate()
            ->first();

        if (
            ! $reservation
            || $ownerDeviceId === null
            || (int) $reservation->reward_device_id !== (int) $ownerDeviceId
            || $reservation->network !== $redemption->network
        ) {
            throw new RuntimeException(
                'Phone reservation does not match the redemption device and network.'
            );
        }

        DB::table('reward_device_phone_numbers')
            ->where('phone_hash', $phoneHash)
            ->where('reward_device_id', $ownerDeviceId)
            ->where('network', $redemption->network)
            ->whereNull('bound_at')
            ->update([
                'bound_at' => $now,
                'updated_at' => $now,
            ]);
    }

    private function ownedReward(int $deviceId, string $rewardId): object
    {
        $reward = DB::table('reward_entitlements as rewards')
            ->join('reward_task_progress as progress', 'progress.id', '=', 'rewards.reward_task_progress_id')
            ->join('reward_participants as participants', 'participants.id', '=', 'progress.reward_participant_id')
            ->join('reward_campaigns as campaigns', 'campaigns.id', '=', 'participants.reward_campaign_id')
            ->where('rewards.public_id', $rewardId)
            ->where('participants.reward_device_id', $deviceId)
            ->where('campaigns.environment', config('rewards.environment'))
            ->select('rewards.*')
            ->first();

        abort_unless($reward, 404, 'Reward not found.');

        return $reward;
    }

    private function redemptionFor(int $entitlementId): ?object
    {
        return DB::table('reward_redemptions')
            ->where('reward_entitlement_id', $entitlementId)
            ->first();
    }

    private function repeatRedemption(
        object $redemption,
        string $network,
        string $phone
    ): array {
        $this->assertRedemptionEnvironment($redemption);

        abort_if(
            $redemption->network !== $network || $redemption->phone !== $phone,
            409,
            'This reward already has a redemption with a locked destination.'
        );

        $result = $this->result($redemption);

        if ($redemption->status === 'delivered') {
            $result['status'] = 'already_claimed';
            $result['message'] = 'You have already claimed this reward.';
        }

        return $result;
    }

    private function markUncertain(int $id): void
    {
        DB::table('reward_redemptions')
            ->where('id', $id)
            ->whereIn('status', ['submitting', 'pending'])
            ->update([
                'status' => 'pending',
                'message' => 'Confirmation unavailable. Check this transaction; '
                    .'do not create another purchase.',
                'updated_at' => now(),
            ]);
    }

    private function result(object $redemption): array
    {
        return [
            'request_id' => $redemption->request_id,
            'environment' => $redemption->environment,
            'network' => $redemption->network,
            'phone' => $redemption->phone,
            'status' => $redemption->status,
            'provider_code' => $redemption->provider_code,
            'message' => $redemption->message,
            'delivered_at' => $redemption->delivered_at,
        ];
    }

    private function phoneHash(string $phone): string
    {
        return hash('sha256', $phone);
    }

    private function money(mixed $value): ?int
    {
        if (! is_string($value) && ! is_int($value) && ! is_float($value)) {
            return null;
        }

        $value = (string) $value;

        if (! preg_match('/^\d{1,9}(?:\.\d{1,2})?$/', $value)) {
            return null;
        }

        $parts = explode('.', $value, 2);

        return ((int) $parts[0] * 100)
            + (int) str_pad($parts[1] ?? '', 2, '0');
    }

    private function assertRedemptionEnvironment(object $redemption): void
    {
        abort_if(
            $redemption->environment !== config('rewards.environment'),
            409,
            'This transaction belongs to a different rewards environment.'
        );
    }

    private function invalid(string $message): never
    {
        throw ValidationException::withMessages([
            'reward' => $message,
        ]);
    }
}