@extends('admin.layout')

@section('title', 'Reward Orders')

@section('content')
    <h1>Reward Orders</h1>

    <p class="muted intro">
        Mobile Data Mart orders and submission attempts recorded by Statusly.
    </p>

    <section class="card">
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Submitted (UTC)</th>
                        <th>Bundle</th>
                        <th>Recipient phone</th>
                        <th>Provider status</th>
                        <th>Statusly reward</th>
                        <th>Order references</th>
                    </tr>
                </thead>

                <tbody>
                    @forelse ($orders as $order)
                        @php
                            $bundle = json_decode($order->bundle_snapshot, true);
                            $providerStatus = trim((string) $order->provider_status);
                        @endphp

                        <tr data-order-row style="cursor: pointer;">
                            <td>
                                <a
                                    href="{{ route('admin.reward-orders.show', $order->reward_id) }}"
                                    data-order-link
                                >
                                    {{ $order->submitted_at }}
                                </a>
                        
                                <small class="help">
                                    {{ ucfirst($order->environment) }}
                                </small>
                            </td>

                            <td>
                                <strong>
                                    {{ $bundle['bundle_name'] ?? 'Data bundle' }}
                                </strong>
                                <small class="help">
                                    {{ strtoupper($order->network) }}
                                    · Quoted ₦{{ number_format($order->quoted_price_kobo / 100, 2) }}
                                </small>
                            </td>

                            <td>
                                <code>{{ $order->phone ?: '—' }}</code>
                            </td>

                            <td>
                                <strong>
                                    {{ $providerStatus === ''
                                        ? 'Awaiting provider status'
                                        : ucfirst(str_replace('_', ' ', $providerStatus)) }}
                                </strong>
                                <small class="help">
                                    Redemption:
                                    {{ $order->redemption_status === 'review'
                                        ? 'Under review'
                                        : ucfirst($order->redemption_status) }}
                                </small>
                            </td>

                            <td>
                                {{ $order->reward_status === 'review'
                                    ? 'Under review'
                                    : ucfirst($order->reward_status) }}

                                <code class="record-id">{{ $order->reward_id }}</code>
                            </td>

                            <td>
                                <small class="help">Statusly request</small>
                                <code class="record-id">{{ $order->request_id }}</code>

                                <small class="help">Mobile Data Mart API order</small>
                                <code class="record-id">
                                    {{ $order->provider_order_id ?: 'Awaiting order ID' }}
                                </code>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="empty muted">
                                No reward orders have been recorded in Statusly yet.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @include('admin.partials.pagination', ['paginator' => $orders])
    </section>
    
    
    <script>
        document.querySelectorAll('[data-order-row]').forEach((row) => {
            row.addEventListener('click', (event) => {
                if (event.target.closest('a, button, input, select, textarea')) return;
                if (window.getSelection()?.toString()) return;
    
                const link = row.querySelector('[data-order-link]');
    
                if (link) window.location.assign(link.href);
            });
        });
    </script>
@endsection