{{-- ============ Activity ============ --}}
@if ($activities->isNotEmpty())
    <section class="dash-panel is-neutral" aria-labelledby="bk-activity-title">
        <x-dash.panel-head id="bk-activity-title" icon="activity" title="History"
            :sub="$activityTotal > $activities->count() ? 'Latest '.$activities->count().' of '.$activityTotal : null" />
        <details class="bk-history">
        <summary>Show what happened ({{ $activityTotal }})</summary>
        <div class="act-scroll bk-activity" tabindex="0" role="region" aria-labelledby="bk-activity-title">
            <ul class="act-list">
                @foreach ($activities as $activity)
                    <li class="act-row">
                        <span class="desk-main">
                            <span class="act-text">{{ rtrim($activity->description, '.') }}</span>
                            <time class="desk-context" datetime="{{ $activity->created_at->toIso8601String() }}" title="{{ $activity->created_at->format('j M Y, H:i T') }}">{{ $activity->created_at->diffForHumans() }}</time>
                        </span>
                    </li>
                @endforeach
            </ul>
        </div>
        </details>
    </section>
@endif
