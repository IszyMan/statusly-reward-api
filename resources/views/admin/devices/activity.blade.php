@extends('admin.layout')

@section('title', 'Installation activity')

@section('content')
    @php
        $eventLabels = [
            'app_opened' => 'App opened',
            'screen_viewed' => 'Screen viewed',
            'status_saved' => 'Status saved',
            'editor_opened' => 'Video Editor opened',
            'editor_exported' => 'Video exported',
            'editor_saved' => 'Edited video saved',
            'editor_share_opened' => 'Share opened from editor',
            'editor_repost_opened' => 'WhatsApp repost opened from editor',
            'rewards_opened' => 'Rewards opened',
            'rewards_campaign_joined' => 'Reward campaign joined',
            'rewards_redemption_response' => 'Reward redemption response received',
        ];

        $screenLabels = [
            'status_home' => 'Status Home',
            'saved' => 'Saved',
            'settings' => 'Settings',
            'status_preview' => 'Status preview',
            'video_editor' => 'Video Editor',
            'rewards' => 'Rewards',
        ];
    @endphp

    <div class="page-heading">
        <div>
            <h1>Installation {{ substr($installation, 0, 12) }}</h1>
            <p class="help">Last activity {{ $lastActivity }} UTC</p>
        </div>

        <a class="button secondary" href="{{ route('admin.registered-devices.index') }}">
            App Activities
        </a>
    </div>

    <section class="card">
        <h2>App launches</h2>

        @forelse ($launches as $launch)
            <div class="file-preview">{{ $launch->occurred_at }} UTC</div>
        @empty
            <p class="muted">No app launches recorded for this installation.</p>
        @endforelse

        @include('admin.partials.pagination', ['paginator' => $launches])
    </section>

    <section class="card">
        <h2>Activity timeline</h2>

        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th scope="col">Date and time, UTC</th>
                        <th scope="col">Activity</th>
                        <th scope="col">Screen</th>
                        <th scope="col">Media</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($events as $event)
                        <tr>
                            <td>{{ $event->occurred_at }}</td>
                            <td>{{ $eventLabels[$event->event] ?? $event->event }}</td>
                            <td>{{ $screenLabels[$event->screen] ?? $event->screen ?? '—' }}</td>
                            <td>{{ $event->media_type ? ucfirst($event->media_type) : '—' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        @include('admin.partials.pagination', ['paginator' => $events])
    </section>
@endsection