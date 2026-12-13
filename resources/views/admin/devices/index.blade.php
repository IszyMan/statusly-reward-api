@extends('admin.layout')

@section('title', 'Rewards & Progress')

@section('content')
    <div class="page-heading">
        <div>
            <h1>Rewards &amp; Progress</h1>
            <p class="help">{{ number_format($devices->total()) }} campaign participants</p>
        </div>
    </div>

    <section class="card">
        <form method="GET" action="{{ route('admin.devices.index') }}" class="device-filter">
            <div>
                <label for="environment">Environment</label>
                <select id="environment" name="environment">
                    <option value="live" @selected($environment === 'live')>Live</option>
                    <option value="sandbox" @selected($environment === 'sandbox')>Sandbox</option>
                </select>
            </div>

            <div>
                <label for="search">Participant</label>
                <input
                    id="search"
                    name="search"
                    type="search"
                    maxlength="120"
                    value="{{ $search }}"
                    placeholder="Device number, public ID or referral code"
                >
            </div>

            <div class="filter-actions">
                <button type="submit">Filter</button>
                @if ($search !== '')
                    <a href="{{ route('admin.devices.index', [
                        'environment' => $environment,
                    ]) }}">Clear</a>
                @endif
            </div>
        </form>
    </section>

    <section class="card">
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th scope="col">Participant</th>
                        <th scope="col">Campaign progress</th>
                        <th scope="col">Access</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($devices as $device)
                        <tr class="statusly-linked-row">
                            <td>
                                <a href="{{ route('admin.devices.show', [
                                    'device' => $device->id,
                                    'environment' => $environment,
                                ]) }}">
                                    <strong>Device #{{ $device->id }}</strong>
                                </a>
                            </td>
                            <td class="device-progress-cell">
                                @forelse ($device->campaigns as $tasks)
                                    @php
                                        $campaign = $tasks->first();
                                        $percent = (int) floor($tasks->avg('percentage'));
                                    @endphp

                                    <div class="device-campaign">
                                        <div class="device-campaign-heading">
                                            <strong>{{ $campaign->campaign_name }}</strong>
                                            <small>{{ $percent }}%</small>
                                        </div>
                                        <progress
                                            class="statusly-progress"
                                            max="100"
                                            value="{{ $percent }}"
                                            aria-label="{{ $campaign->campaign_name }} progress"
                                        ></progress>
                                    </div>
                                @empty
                                    <span class="muted">No task progress yet</span>
                                @endforelse
                            </td>
                            <td>
                                <span class="badge {{ $device->blocked_at ? 'badge-review' : 'badge-delivered' }}">
                                    {{ $device->blocked_at ? 'Blocked' : 'Enabled' }}
                                </span>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="3" class="empty muted">
                                No campaign participants match these filters.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @include('admin.partials.pagination', ['paginator' => $devices])
    </section>
@endsection