{{-- Sales and bookings on the left; activity fills the right column and
     scrolls inside it, so neither side leaves a gap under the other. --}}
<div class="dash-lower">
    <div class="dash-lower-main">
        <section class="dash-panel is-opportunities" aria-labelledby="opportunities-title">
            <x-dash.panel-head id="opportunities-title" icon="opportunities" title="Open opportunities"
                :sub="$opportunities['total'] > $opportunities['rows']->count() ? 'Latest '.$opportunities['rows']->count().' of '.$opportunities['total'] : 'Leads and enquiries still to win'">
                <a href="{{ route('leads.index') }}" class="dash-link">Leads</a>
                <a href="{{ route('enquiries.index') }}" class="dash-link">Enquiries</a>
            </x-dash.panel-head>
            <div>
                @forelse ($opportunities['rows'] as $row)
                    <a href="{{ $row['url'] }}" class="work-row has-kind">
                        <span class="work-kind {{ $row['type'] === 'Lead' ? 'is-lead' : '' }}">{{ $row['type'] }}</span>
                        <span class="desk-main">
                            <span class="desk-title">{{ $row['name'] }}</span>
                            <span class="desk-context">{{ $row['record']->destination ?: 'No destination yet' }}</span>
                        </span>
                        <span class="work-next {{ ! $row['next'] || $row['next']->isPast() ? 'is-open' : '' }}">
                            @if (! $row['next'])
                                No follow-up set
                            @elseif ($row['next']->isPast())
                                Follow-up overdue
                            @else
                                Follow up {{ $row['next']->isToday() ? 'today' : $row['next']->format('j M') }}
                            @endif
                        </span>
                        <span class="work-status"><x-status-badge :color="$row['record']->status->badgeColor()" :label="$row['record']->status->label()" /></span>
                    </a>
                @empty
                    <p class="dash-none">No open leads or enquiries.</p>
                @endforelse
            </div>
        </section>

        <section class="dash-panel is-bookings" aria-labelledby="bookings-title">
            <x-dash.panel-head id="bookings-title" icon="bookings" title="Recent bookings" sub="Value and what is still owed">
                <a href="{{ route('bookings.index') }}" class="dash-link">View all</a>
            </x-dash.panel-head>
            <div>
                @forelse ($recentBookings as $booking)
                    @php
                        $value = $booking->totalCharged();
                        $due = $booking->amountRemaining();
                    @endphp
                    <a href="{{ route('bookings.show', $booking) }}" class="work-row has-kind">
                        <span class="work-ref">#{{ $booking->number }}</span>
                        <span class="desk-main">
                            <span class="desk-title">{{ $booking->customer->name }}</span>
                            <span class="desk-context">{{ $booking->trip->destination }}{{ $booking->trip->start_date ? ' · '.$booking->trip->start_date->format('j M Y') : '' }}</span>
                        </span>
                        <span class="work-money">
                            @if ($value <= 0)
                                <span class="desk-context">Not priced</span>
                            @else
                                <span class="desk-title">{{ number_format($value, 0) }}</span>
                                @if (! $booking->isBillable())
                                    <span class="desk-context">Nothing due</span>
                                @else
                                    <span class="desk-context {{ $due > 0 ? 'is-open' : 'is-ok' }}">{{ $due > 0 ? number_format($due, 0).' due' : 'Paid in full' }}</span>
                                @endif
                            @endif
                        </span>
                        <span class="work-status"><x-status-badge :color="$booking->status->badgeColor()" :label="$booking->status->label()" /></span>
                    </a>
                @empty
                    <p class="dash-none">No bookings yet.</p>
                @endforelse
            </div>
        </section>
    </div>

    <section class="dash-panel is-activity dash-lower-side {{ $activityByDay->isEmpty() ? 'is-empty' : '' }}" aria-labelledby="activity-title">
        <x-dash.panel-head id="activity-title" icon="activity" title="Activity" sub="What your team did">
            @if ($totalActivityCount > 0)
                <a href="{{ route('activity.index') }}" class="dash-link">{{ $activityByDay->flatten(1)->count() }} of {{ $totalActivityCount }} &middot; View all</a>
            @endif
        </x-dash.panel-head>
        <div class="act-card">
            <div class="act-scroll" tabindex="0" role="region" aria-labelledby="activity-title">
                @forelse ($activityByDay as $day => $events)
                    <p class="act-day">{{ $day }}</p>
                    <ul class="act-list">
                        @foreach ($events as $event)
                            <li class="act-row">
                                <time datetime="{{ $event['at']->toIso8601String() }}" title="{{ $event['at']->format('j M Y, H:i T') }}">{{ $event['at']->gt(now()->subMinute()) ? 'Now' : $event['at']->diffForHumans(['short' => true, 'syntax' => \Carbon\CarbonInterface::DIFF_ABSOLUTE]) }}</time>
                                <span class="desk-main">
                                    <span class="act-text">{{ $event['text'] }}</span>
                                    <span class="desk-context">{{ $event['place'] ? $event['place'].' · ' : '' }}{{ $event['actor'] }}</span>
                                </span>
                            </li>
                        @endforeach
                    </ul>
                @empty
                    <p class="dash-none">No activity yet.</p>
                @endforelse
            </div>
        </div>
    </section>
</div>
