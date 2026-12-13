{{-- What the team did on one record, latest first. $activities is capped, $total is the real count. --}}
@props(['activities', 'total'])

<section class="dash-panel is-activity" aria-labelledby="activity-title">
    <x-dash.panel-head id="activity-title" icon="activity" title="Activity"
        :sub="$total > $activities->count() ? 'Showing the latest '.$activities->count().' of '.$total : ($total ? 'Latest first' : null)" />
    @if ($activities->isEmpty())
        <p class="dash-none">Nothing recorded yet.</p>
    @else
        <div class="act-scroll bk-activity" tabindex="0" role="region" aria-labelledby="activity-title">
            <ol class="act-list">
                @foreach ($activities as $activity)
                    <li class="act-row">
                        <span class="act-text">{{ $activity->description }}</span>
                        <span class="desk-context"><time datetime="{{ $activity->created_at->toIso8601String() }}" title="{{ $activity->created_at->format('j M Y, g:i A') }}">{{ $activity->created_at->diffForHumans() }}</time> &middot; {{ $activity->causer->name ?? 'System' }}</span>
                    </li>
                @endforeach
            </ol>
        </div>
    @endif
</section>
