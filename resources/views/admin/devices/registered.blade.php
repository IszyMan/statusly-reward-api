@extends('admin.layout')

@section('title', 'App Activities')

@section('content')
    <div class="page-heading">
        <div>
            <h1>App Activities</h1>
            <p class="help">
                {{ number_format($installations->total()) }} installations
            </p>
        </div>
    </div>

    <section class="card">
        <form
            method="GET"
            action="{{ route('admin.registered-devices.index') }}"
            class="device-filter"
        >
            <div>
                <label for="installation-search">Installation ID</label>
                <input
                    id="installation-search"
                    name="search"
                    type="search"
                    maxlength="64"
                    value="{{ $search }}"
                    placeholder="Enter the start of an installation ID"
                >
            </div>

            <div class="filter-actions">
                <button type="submit">Search</button>
                @if ($search !== '')
                    <a href="{{ route('admin.registered-devices.index') }}">Clear</a>
                @endif
            </div>
        </form>

        @error('search')
            <p class="help" role="alert">{{ $message }}</p>
        @enderror
    </section>

    <section class="card">
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th scope="col">Installation</th>
                        <th scope="col">Device</th>
                        <th scope="col">Model</th>
                        <th scope="col">Country</th>
                        <th scope="col">City</th>
                        <th scope="col">App version</th>
                        <th scope="col">Last activity, UTC</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($installations as $installation)
                        <tr class="statusly-linked-row">
                            <td>
                                <a href="{{ route('admin.registered-devices.show', [
                                    'installation' => $installation->installation_hash,
                                ]) }}">
                                    <strong>
                                        {{ substr($installation->installation_hash, 0, 12) }}
                                    </strong>
                                </a>
                            </td>
                            @php
                                $profile = $profiles->get($installation->installation_hash);
                            @endphp
                            
                            <td>{{ $profile?->device_name ?? '—' }}</td>
                            <td>{{ $profile?->device_model ?? '—' }}</td>
                            <td>{{ $profile?->country ?? '—' }}</td>
                            <td>{{ $profile?->city ?? '—' }}</td>
                            <td>{{ $profile?->app_version ?? '—' }}</td>
                            <td>{{ $installation->last_activity_at }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="empty muted">
                                No app activity matches this search.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @include('admin.partials.pagination', ['paginator' => $installations])
    </section>
@endsection