<style>
    .app-activity {
        margin-block: 24px;
    }

    .app-activity-toolbar,
    .app-activity-filters {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 10px;
    }

    .app-activity-toolbar {
        justify-content: space-between;
        margin-bottom: 12px;
    }

    .app-activity-toolbar h2,
    .app-activity-toolbar p {
        margin: 0;
    }

    .app-activity-chart-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(min(100%, 280px), 1fr));
        gap: 16px;
    }

    .app-activity-days {
        display: grid;
        grid-template-columns: repeat(var(--day-count), minmax(0, 1fr));
        gap: clamp(2px, .7vw, 8px);
        margin-top: 14px;
    }

    .app-activity-day {
        min-width: 0;
        text-align: center;
    }

    .app-activity-track {
        height: 132px;
        display: flex;
        align-items: flex-end;
        justify-content: center;
        border-bottom: 1px solid #aebdb9;
    }

    .app-activity-bar {
        width: min(100%, 32px);
        background: #147d70;
        border-radius: 5px 5px 0 0;
    }

    .app-activity-date {
        display: block;
        min-height: 28px;
        margin-top: 5px;
        font-size: 11px;
        line-height: 1.15;
        white-space: nowrap;
    }
    
    .app-activity-date > span {
        display: block;
    }
    
    .app-activity-month {
        color: #526763;
        font-size: 10px;
    }

    .app-activity-breakdown {
        display: grid;
        gap: 12px;
    }

    .app-activity-metric {
        display: flex;
        justify-content: space-between;
        gap: 10px;
    }

    .app-activity-breakdown meter {
        display: block;
        width: 100%;
        height: 12px;
        accent-color: #147d70;
    }
</style>

<section class="app-activity" aria-labelledby="app-activity-title">
    <div class="app-activity-toolbar">
        <div>
            <h2 id="app-activity-title">App Activity</h2>
            <p class="muted">
                Last {{ $appActivity['days'] }} calendar days, including today · WAT
            </p>
        </div>

        <nav class="app-activity-filters" aria-label="App activity date range">
            @foreach ([7, 30] as $days)
                <a
                    class="button {{ $appActivity['days'] === $days ? '' : 'secondary' }}"
                    href="{{ route('admin.dashboard', ['activity_days' => $days]) }}"
                    @if ($appActivity['days'] === $days) aria-current="page" @endif
                >
                    {{ $days }} days
                </a>
            @endforeach
        </nav>
    </div>

    <div class="stats">
        @foreach ($appActivity['totals'] as $label => $count)
            <div class="card">
                <span class="muted">{{ $label }}</span>
                <strong class="stat-number">{{ number_format($count) }}</strong>
            </div>
        @endforeach
    </div>

    <section class="card" aria-labelledby="daily-activity-title">
        <h3 id="daily-activity-title">Daily active installations</h3>

        @if ($appActivity['totals']['Activity events'] === 0)
            <p class="muted">No activity recorded for this period.</p>
        @else
            <div
                class="app-activity-days"
                style="--day-count: {{ $appActivity['days'] }};"
                aria-hidden="true"
            >
                @foreach ($appActivity['daily'] as $day)
                    <div
                        class="app-activity-day"
                        title="{{ $day['label'] }}: {{ number_format($day['count']) }} active installations"
                    >
                        <div class="app-activity-track">
                            <div
                                class="app-activity-bar"
                                style="height: {{ round($day['count'] / $appActivity['daily_max'] * 100, 2) }}%;"
                            ></div>
                        </div>
                        <span class="app-activity-date">
                            @if (
                                $appActivity['days'] === 7
                                || $loop->first
                                || $loop->last
                                || ($loop->index % 7 === 0 && $loop->remaining > 1)
                            )
                                @php([$dayNumber, $month] = explode(' ', $day['label'], 2))
                        
                                <span>{{ $dayNumber }}</span>
                                <span class="app-activity-month">{{ $month }}</span>
                            @endif
                        </span>
                    </div>
                @endforeach
            </div>

            <details style="margin-top: 12px;">
                <summary>View daily counts</summary>
                <div class="table-wrap">
                    <table>
                        <thead>
                            <tr>
                                <th scope="col">Date</th>
                                <th scope="col">Active installations</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($appActivity['daily'] as $day)
                                <tr>
                                    <td>{{ $day['label'] }}</td>
                                    <td>{{ number_format($day['count']) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </details>
        @endif
    </section>

    <div class="app-activity-chart-grid">
        @foreach ([
            'Screen visits' => $appActivity['screens'],
            'Editor actions' => $appActivity['editor'],
            'Top countries' => $appActivity['countries'],
            'Top cities' => $appActivity['cities'],
        ] as $heading => $metrics)
            @php($maximum = max(array_merge([1], array_values($metrics))))

            <section class="card">
                <h3>{{ $heading }}</h3>

                <div class="app-activity-breakdown">
                    @forelse ($metrics as $label => $count)
                        <div>
                            <div class="app-activity-metric">
                                <span>{{ $label }}</span>
                                <strong>{{ number_format($count) }}</strong>
                            </div>
                            <meter
                                min="0"
                                max="{{ $maximum }}"
                                value="{{ $count }}"
                                aria-label="{{ $label }}"
                            ></meter>
                        </div>
                    @empty
                        <p class="muted">No location data for active installations in this period.</p>
                    @endforelse
                </div>
            </section>
        @endforeach
    </div>
</section>