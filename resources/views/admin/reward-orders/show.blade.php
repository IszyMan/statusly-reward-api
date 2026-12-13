@extends('admin.layout')

@section('title', 'Order Details')

@section('content')
    <style>
        .reward-order {
            --ink: #192f28;
            --muted: #4d655c;
            --green: #0b5945;
            --line: #e2eae4;
            max-width: 1120px;
            margin: 0 auto;
            color: var(--ink);
        }

        .reward-order * { box-sizing: border-box; }
        .reward-order h1, .reward-order h2, .reward-order p { margin: 0; }
        .reward-order h1 { font-size: clamp(24px, 4vw, 32px); line-height: 1.2; }
        .reward-order h2 { font-size: 17px; line-height: 1.3; }

        .reward-order .ro-back {
            display: inline-block;
            margin-bottom: 14px;
            color: var(--green);
            font-weight: 700;
        }

        .reward-order .ro-hero {
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 16px;
            padding: clamp(18px, 4vw, 28px);
            border: 1px solid #dfeac6;
            border-radius: 18px;
            background: linear-gradient(135deg, #f3f9e2, #eaf5d4);
        }

        .reward-order .ro-plan {
            margin-top: 6px;
            color: var(--muted);
            overflow-wrap: anywhere;
        }

        .reward-order .ro-price { font-size: 20px; font-weight: 800; }
        .reward-order .ro-price small {
            display: block;
            color: var(--muted);
            font-size: 12px;
            font-weight: 700;
        }

        .reward-order .ro-statuses {
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
            margin-top: 14px;
        }

        .reward-order .ro-badge {
            display: inline-block;
            padding: 5px 10px;
            border-radius: 20px;
            background: #edf2ef;
            font-size: 12px;
            font-weight: 800;
        }

        .reward-order .ro-badge--positive { background: #def1e6; color: #0b5945; }
        .reward-order .ro-badge--attention { background: #fff1d9; color: #704812; }
        .reward-order .ro-badge--failed { background: #fce9e7; color: #952820; }

        .reward-order .ro-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 16px;
            margin-top: 16px;
        }

        .reward-order .ro-card {
            min-width: 0;
            padding: 18px;
            border: 1px solid var(--line);
            border-radius: 16px;
            background: #fff;
        }

        .reward-order .ro-section { margin-top: 16px; }

        .reward-order .ro-fields {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 14px 18px;
            margin: 14px 0 0;
        }

        .reward-order .ro-fields dt { color: var(--muted); font-size: 12px; font-weight: 700; }
        .reward-order .ro-fields dd { margin: 4px 0 0; font-weight: 700; overflow-wrap: anywhere; }
        .reward-order code { font-size: .9em; overflow-wrap: anywhere; }
        .reward-order .ro-note { margin-top: 10px; color: var(--muted); line-height: 1.5; }

        .reward-order .ro-confirm {
            display: grid;
            grid-template-columns: 18px minmax(0, 1fr);
            align-items: start;
            gap: 10px;
            margin-top: 14px;
            padding: 12px;
            border: 1px solid #dfeac6;
            border-radius: 10px;
            background: #f7fbea;
        }
        
        .reward-order .ro-confirm > input[type="checkbox"] {
            width: 18px;
            min-width: 0;
            max-width: 18px;
            height: 18px;
            min-height: 0;
            max-height: 18px;
            margin: 2px 0 0;
            padding: 0;
            accent-color: #0b5945;
        }
        
        .reward-order .ro-confirm > span {
            min-width: 0;
            line-height: 1.45;
            overflow-wrap: anywhere;
        }

        .reward-order .ro-button {
            display: inline-block;
            margin-top: 14px;
            min-height: 42px;
            padding: 9px 16px;
            border: 1px solid #badb89;
            border-radius: 10px;
            background: #d4f58f;
            color: var(--ink);
            font: inherit;
            font-weight: 800;
            cursor: pointer;
        }

        .reward-order .ro-button:hover { background: #c9ee79; }
        .reward-order .ro-button--secondary {
            background: #fff;
            color: var(--green);
            border-color: #b7d0c4;
        }
        .reward-order .ro-button--secondary:hover { background: #edf6ef; }

        .reward-order .ro-button:focus-visible,
        .reward-order a:focus-visible {
            outline: 2px solid var(--green);
            outline-offset: 3px;
        }

        .reward-order .ro-error {
            margin: 12px 0;
            padding: 12px;
            border-radius: 10px;
            background: #fce9e7;
            color: #952820;
        }

        .reward-order .ro-table-wrap { overflow-x: auto; margin-top: 12px; }
        .reward-order table { width: 100%; min-width: 700px; border-collapse: collapse; }

        .reward-order th, .reward-order td {
            padding: 10px 8px;
            text-align: left;
            border-bottom: 1px solid var(--line);
        }

        .reward-order th { color: var(--muted); font-size: 12px; }

        @media (max-width: 760px) {
            .reward-order .ro-grid { grid-template-columns: 1fr; }
        }

        @media (max-width: 420px) {
            .reward-order .ro-fields { grid-template-columns: 1fr; }
        }
    </style>

    @php
        $bundle = json_decode($order->bundle_snapshot, true) ?: [];
        $displayPrice = '₦'.number_format($order->quoted_price_kobo / 100, 2);

        $statusLabel = static fn ($status) => match ($status) {
            'review' => 'Under review',
            null, '' => 'Awaiting status',
            default => ucfirst(str_replace('_', ' ', $status)),
        };

        $statusTone = static fn ($status) => match ($status) {
            'fulfilled', 'delivered' => 'ro-badge--positive',
            'refunded', 'failed', 'cancelled' => 'ro-badge--failed',
            'review', 'pending', 'processing', 'submitting' => 'ro-badge--attention',
            default => '',
        };

        $recipientDetails = [
            'Recipient phone' => $order->phone,
            'Network' => strtoupper($order->network),
            'Validity' => $bundle['validity_label'] ?? '—',
            'Environment' => ucfirst($order->environment),
        ];

        $referenceDetails = [
            'Reward ID' => $order->reward_id,
            'Statusly request' => $order->request_id,
            'Mobile Data Mart API order' => $order->provider_order_id ?: '—',
            'Listing ID' => $bundle['variation_code'] ?? '—',
        ];

        $showCheck = $order->environment === config('rewards.environment')
            && in_array($order->status, ['submitting', 'pending'], true)
            && filled($order->provider_order_id);
    @endphp

    <div class="reward-order">
        <a class="ro-back" href="{{ route('admin.reward-orders.index') }}">
            ← Reward Orders
        </a>

        @if ($errors->any())
            <div class="ro-error" role="alert">{{ $errors->first() }}</div>
        @endif

        <header class="ro-hero">
            <div>
                <h1>Order Details</h1>
                <p class="ro-plan">{{ $bundle['bundle_name'] ?? 'Data reward' }}</p>

                <div class="ro-statuses">
                    <span class="ro-badge {{ $statusTone($order->provider_status) }}">
                        Mobile Data Mart · {{ $statusLabel($order->provider_status) }}
                    </span>

                    <span class="ro-badge {{ $statusTone($order->reward_status) }}">
                        Statusly · {{ $statusLabel($order->reward_status) }}
                    </span>
                </div>
            </div>

            <div class="ro-price">
                <small>Quoted price</small>
                {{ $displayPrice }}
            </div>
        </header>

        <div class="ro-grid">
            <section class="ro-card">
                <h2>Recipient and bundle</h2>

                <dl class="ro-fields">
                    @foreach ($recipientDetails as $label => $value)
                        <div>
                            <dt>{{ $label }}</dt>
                            <dd>{{ $value }}</dd>
                        </div>
                    @endforeach
                </dl>
            </section>

            <section class="ro-card">
                <h2>Order references</h2>

                <dl class="ro-fields">
                    @foreach ($referenceDetails as $label => $value)
                        <div>
                            <dt>{{ $label }}</dt>
                            <dd><code>{{ $value }}</code></dd>
                        </div>
                    @endforeach
                </dl>
            </section>
        </div>

        <section class="ro-card ro-section">
            <h2>Delivery activity</h2>

            <dl class="ro-fields">
                <div>
                    <dt>Statusly redemption</dt>
                    <dd>{{ $statusLabel($order->status) }}</dd>
                </div>
                <div>
                    <dt>Submitted (UTC)</dt>
                    <dd>{{ $order->submitted_at }}</dd>
                </div>
                <div>
                    <dt>Last checked (UTC)</dt>
                    <dd>{{ $order->checked_at ?: '—' }}</dd>
                </div>
                <div>
                    <dt>Delivered (UTC)</dt>
                    <dd>{{ $order->delivered_at ?: '—' }}</dd>
                </div>
            </dl>

            @if ($order->message)
                <p class="ro-note">{{ $order->message }}</p>
            @endif

            @if ($showCheck)
                <form method="POST" action="{{ route('admin.reward-orders.check', $order->reward_id) }}">
                    @csrf
                    <button class="ro-button ro-button--secondary" type="submit">
                        Check delivery
                    </button>
                </form>
            @endif
        </section>

        @if ($canBuyAgain)
            <section class="ro-card ro-section">
                <h2>Replacement purchase</h2>

                <p class="ro-note">
                    Send the same bundle to <strong>{{ $order->phone }}</strong>
                    on {{ strtoupper($order->network) }}.
                    Statusly checks the listing before submitting.
                    Mobile Data Mart charges the live price.
                </p>

                <form method="POST" action="{{ route('admin.reward-orders.retry', $order->reward_id) }}">
                    @csrf
                    <input type="hidden" name="request_id" value="{{ $order->request_id }}">

                    <label class="ro-confirm">
                        <input type="checkbox" name="confirm_undelivered" value="1" required>
                        <span>
                            I verified there was no delivery, any charge was fully refunded,
                            and no other replacement has been purchased.
                        </span>
                    </label>

                    <button class="ro-button" type="submit">Buy again</button>
                </form>
            </section>
        @endif

        @if ($history->isNotEmpty())
            <section class="ro-card ro-section">
                <h2>Previous attempts</h2>

                <div class="ro-table-wrap">
                    <table>
                        <thead>
                            <tr>
                                <th>Submitted (UTC)</th>
                                <th>Provider status</th>
                                <th>Quoted price</th>
                                <th>Statusly request</th>
                                <th>Mobile Data Mart order</th>
                                <th>Admin ID</th>
                            </tr>
                        </thead>

                        <tbody>
                            @foreach ($history as $attempt)
                                <tr>
                                    <td>{{ $attempt->submitted_at }}</td>
                                    <td>
                                        <span class="ro-badge {{ $statusTone($attempt->provider_status) }}">
                                            {{ $statusLabel($attempt->provider_status) }}
                                        </span>
                                    </td>
                                    <td>₦{{ number_format($attempt->quoted_price_kobo / 100, 2) }}</td>
                                    <td><code>{{ $attempt->request_id }}</code></td>
                                    <td><code>{{ $attempt->provider_order_id }}</code></td>
                                    <td>{{ $attempt->replaced_by }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </section>
        @endif
    </div>
@endsection