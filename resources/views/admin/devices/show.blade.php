@extends('admin.layout')

@section('title', 'Participant progress')

@section('content')
    @if ($errors->any())
        <div class="error" role="alert">{{ $errors->first() }}</div>
    @endif

    @if (session('success'))
        <div class="success" role="status">{{ session('success') }}</div>
    @endif

    <div class="page-heading">
        <div>
            <h1>Device #{{ $profile->id }}</h1>
            <p class="help">
                {{ ucfirst($environment) }} ·
                {{ $profile->archived_at ? 'Archived' : ($profile->blocked_at ? 'Blocked' : 'Enabled') }}
            </p>
            @if ($profile->block_reason)
                <p class="help">{{ $profile->block_reason }}</p>
            @endif
        </div>

        <a class="button secondary" href="{{ route('admin.devices.index', [
            'environment' => $environment,
        ]) }}">
            Rewards &amp; Progress
        </a>
    </div>

    <section class="card">
        <h2>Campaign tasks</h2>

        @forelse ($progress->getCollection()->groupBy('campaign_id') as $tasks)
            <div class="device-campaign">
                <h3>{{ $tasks->first()->campaign_name }}</h3>

                @foreach ($tasks as $item)
                    @include('admin.devices.task-progress', ['item' => $item])
                @endforeach
            </div>
        @empty
            <p class="muted">No campaign tasks in this environment.</p>
        @endforelse

        @include('admin.partials.pagination', ['paginator' => $progress])
    </section>

    <section class="card" id="invited-friends">
        <div class="page-heading">
            <div>
                <h2>Invited devices</h2>
                <p class="help">
                    Referral code <strong>{{ $profile->referral_code }}</strong>
                    · {{ number_format($friends->total()) }} invited
                </p>

                @if ($inviter)
                    <p class="help">
                        Invited by
                        <a href="{{ route('admin.devices.show', [
                            'device' => $inviter->id,
                            'environment' => $environment,
                        ]) }}">Device #{{ $inviter->id }}</a>
                    </p>
                @endif
            </div>
        </div>

        @forelse ($friends as $friend)
            <article class="friend-card">
                <div class="page-heading">
                    <div>
                        <a href="{{ route('admin.devices.show', [
                            'device' => $friend->id,
                            'environment' => $environment,
                        ]) }}">
                            <strong>Device #{{ $friend->id }}</strong>
                        </a>
                        <small class="help">Invited {{ $friend->attributed_at }} UTC</small>
                    </div>

                    <span class="badge">
                        {{ number_format($friend->saved_count) }} distinct saves
                    </span>
                </div>

                @forelse ($friend->credits as $credit)
                    <p class="help">
                        Referral credited for {{ $credit->campaign_name }}
                        · {{ $credit->task['title'] }}
                    </p>
                @empty
                    <p class="help">No referral credit recorded.</p>
                @endforelse

                @forelse ($friend->campaignTasks->groupBy('campaign_id') as $tasks)
                    <div class="device-campaign">
                        <h3>{{ $tasks->first()->campaign_name }}</h3>
                        @foreach ($tasks as $item)
                            @include('admin.devices.task-progress', ['item' => $item])
                        @endforeach
                    </div>
                @empty
                    <p class="muted">
                        {{ $friend->enrolment_count > 0
                            ? 'Campaign joined. No task progress recorded yet.'
                            : 'This device has not joined a campaign in this environment.' }}
                    </p>
                @endforelse
            </article>
        @empty
            <p class="muted">No invited devices in this environment.</p>
        @endforelse

        @include('admin.partials.pagination', ['paginator' => $friends])
    </section>

    @if (
        $resetLogs->isNotEmpty()
        || (! $profile->archived_at && $environment === config('vtpass.environment'))
    )
        <details class="card">
            <summary>Device maintenance</summary>
            @include('admin.devices._maintenance')
        </details>
    @endif
@endsection