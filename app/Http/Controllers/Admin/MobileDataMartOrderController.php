<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\RewardRedemptionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

final class MobileDataMartOrderController extends Controller
{
    public function index(): Response
    {
        $orders = DB::table('reward_redemptions as redemption')
            ->join(
                'reward_entitlements as reward',
                'reward.id',
                '=',
                'redemption.reward_entitlement_id'
            )
            ->where('redemption.provider', 'mobile_data_mart')
            ->orderByDesc('redemption.submitted_at')
            ->orderByDesc('redemption.id')
            ->paginate(25, [
                'reward.public_id as reward_id',
                'reward.status as reward_status',
                'redemption.request_id',
                'redemption.provider_order_id',
                'redemption.environment',
                'redemption.status as redemption_status',
                'redemption.provider_status',
                'redemption.network',
                'redemption.phone',
                'redemption.bundle_snapshot',
                'redemption.quoted_price_kobo',
                'redemption.submitted_at',
            ]);

        return response()
            ->view('admin.reward-orders.index', compact('orders'))
            ->header('Cache-Control', 'no-store, private');
    }

    public function show(string $rewardId): Response
    {
        $order = DB::table('reward_redemptions as r')
            ->join('reward_entitlements as e', 'e.id', '=', 'r.reward_entitlement_id')
            ->where('e.public_id', $rewardId)
            ->where('r.provider', 'mobile_data_mart')
            ->first([
                'r.*',
                'e.public_id as reward_id',
                'e.status as reward_status',
                'e.delivered_at as reward_delivered_at',
            ]);

        abort_unless($order, 404);

        $history = DB::table('reward_order_history')
            ->where('reward_entitlement_id', $order->reward_entitlement_id)
            ->orderByDesc('id')
            ->get([
                'request_id',
                'provider_order_id',
                'provider_status',
                'quoted_price_kobo',
                'submitted_at',
                'replaced_by',
            ]);

        $canBuyAgain = $order->environment === 'live'
            && config('rewards.environment') === 'live'
            && $order->status === 'review'
            && $order->reward_status === 'review'
            && $order->delivered_at === null
            && $order->reward_delivered_at === null
            && filled($order->provider_order_id)
            && in_array($order->provider_status, ['refunded', 'failed'], true);

        return response()
            ->view('admin.reward-orders.show', compact('order', 'history', 'canBuyAgain'))
            ->header('Cache-Control', 'no-store, private');
    }

    public function check(
        string $rewardId,
        RewardRedemptionService $redemptions
    ): RedirectResponse {
        $order = DB::table('reward_redemptions as r')
            ->join('reward_entitlements as e', 'e.id', '=', 'r.reward_entitlement_id')
            ->join('reward_task_progress as p', 'p.id', '=', 'e.reward_task_progress_id')
            ->join('reward_participants as rp', 'rp.id', '=', 'p.reward_participant_id')
            ->where('e.public_id', $rewardId)
            ->where('r.provider', 'mobile_data_mart')
            ->whereIn('r.status', ['submitting', 'pending'])
            ->whereNotNull('r.provider_order_id')
            ->first(['rp.reward_device_id']);

        abort_unless($order, 404);

        $redemptions->check((int) $order->reward_device_id, $rewardId);

        return redirect()->route('admin.reward-orders.show', $rewardId);
    }

    public function retry(
        Request $request,
        string $rewardId,
        RewardRedemptionService $redemptions
    ): RedirectResponse {
        $data = $request->validate([
            'request_id' => ['required', 'string', 'max:60'],
            'confirm_undelivered' => ['accepted'],
        ]);

        $redemptions->retryMobileDataMartOrder(
            $rewardId,
            $data['request_id'],
            (string) $request->user()->getAuthIdentifier()
        );

        return redirect()->route('admin.reward-orders.show', $rewardId);
    }
}