@extends('layouts.app')

@section('title', 'Trips')

@section('content')
@inject('ownership', 'App\Services\OwnershipService')
@php
    $staff = $ownership->staff();
    $keys = ['q', 'status', 'readiness', 'owner'];
    $link = fn (array $query) => route('trips.index', array_filter([...request()->only($keys), ...$query]));
    $filtered = request()->anyFilled($keys);
@endphp

<div class="dash bk">
    <x-ix.head title="Trips">
        @if ($totalTrips === 0)
            Every journey you are planning, from first dates to the day they leave.
        @else
            <strong>{{ number_format($activeTrips) }}</strong> in progress.
            @if ($departingSoonCount > 0)
                <strong>{{ number_format($departingSoonCount) }}</strong> {{ $departingSoonCount === 1 ? 'leaves' : 'leave' }} in the next 7 days.
            @else
                Nobody leaves in the next 7 days.
            @endif
        @endif
        <x-slot:actions>
            @can('create', \App\Models\Trip::class)
                <a href="{{ route('trips.create') }}" class="bk-hero-btn is-main">Create trip</a>
            @endcan
        </x-slot:actions>
    </x-ix.head>

    @if ($totalTrips > 0)
        <nav class="ix-stages" aria-label="Filter by stage">
            <x-ix.stage label="All" :count="$totalTrips" hue="navy" :href="$link(['status' => null])" :active="! request()->filled('status')" />
            @foreach ($statuses as $status)
                <x-ix.stage :label="$status->label()" :count="$statusCounts[$status->value] ?? 0" :hue="$status->badgeColor()"
                            :href="$link(['status' => $status->value])" :active="request('status') === $status->value" />
            @endforeach
        </nav>
    @endif

    <section class="dash-panel is-action {{ $attentionTotal === 0 ? 'is-clear' : '' }}" aria-labelledby="trip-attention">
        <x-dash.panel-head id="trip-attention" :icon="$attentionTotal === 0 ? 'clear' : 'action'"
            :title="$attentionTotal === 0 ? 'All journeys are on track' : 'Needs your attention ('.$attentionTotal.')'"
            :sub="$attentionTotal === 0 ? 'No missing itineraries or overdue follow-ups.' : 'Ready trips without an itinerary, then overdue follow-ups'">
            @if ($attentionTotal > $attentionShown)
                <span class="desk-hint">Showing {{ $attentionShown }} of {{ number_format($attentionTotal) }}</span>
            @endif
        </x-dash.panel-head>
        @if ($attentionItems->isNotEmpty())
            <ul class="desk-list">
                @foreach ($attentionItems as $row)
                    @php $trip = $row['trip']; $missing = $row['type'] === 'missing_itinerary'; @endphp
                    <li class="desk-row is-plain relative {{ $missing ? 'is-soon' : 'is-late' }}">
                        <span><span class="ix-tag {{ $missing ? 'hue-amber' : 'hue-red' }}">{{ $missing ? 'Itinerary' : 'Follow-up' }}</span></span>
                        <span class="desk-main">
                            <a href="{{ route('trips.show', $trip) }}" class="desk-title ix-link">{{ $trip->customer->name }}, {{ $trip->destination }}</a>
                            <span class="desk-context">{{ $missing ? 'No itinerary yet' : ($row['followUp']->reason ?: 'Overdue follow-up, no reason noted') }}</span>
                        </span>
                        <span class="desk-when desk-relative">
                            @if (! $missing)
                                {{ $row['followUp']->due_at->diffForHumans(null, true) }} late
                            @elseif (! $trip->start_date)
                                Dates not set
                            @else
                                {{ $trip->start_date->lt(today()) ? 'Left' : 'Leaves' }} {{ $trip->start_date->isToday() ? 'today' : $trip->start_date->format('j M Y') }}
                            @endif
                        </span>
                        <span class="desk-go" aria-hidden="true">&rsaquo;</span>
                    </li>
                @endforeach
            </ul>
            @if ($missingItineraryCount > 8)
                <div class="desk-more"><a href="{{ route('trips.index', ['readiness' => 'missing_itinerary']) }}">See all {{ number_format($missingItineraryCount) }} trips without an itinerary</a></div>
            @endif
        @endif
    </section>

    <section class="dash-panel is-departures" aria-labelledby="trip-list">
        <x-dash.panel-head id="trip-list" icon="departures" title="{{ $filtered ? 'Matching trips' : 'All trips' }}"
            :sub="$trips->total() > 0 ? 'Showing '.$trips->firstItem().' to '.$trips->lastItem().' of '.number_format($trips->total()).', next to leave first' : null">
            <a href="{{ route('supplier-calendar') }}" class="dash-link">Open calendar</a>
        </x-dash.panel-head>

        @if ($totalTrips > 0)
            <x-ix.tools :action="route('trips.index')" placeholder="Customer, phone or destination" :keep="['status']" :filters="['readiness', 'owner']">
                <label class="bk-label">Show
                    <select name="readiness" class="bk-input" onchange="this.form.submit()">
                        <option value="">Every trip</option>
                        <option value="customer_answered" @selected(request('readiness') === 'customer_answered')>Customer answered ({{ $answeredCount }})</option>
                        <option value="departing_soon" @selected(request('readiness') === 'departing_soon')>Leaving in 7 days ({{ $departingSoonCount }})</option>
                        <option value="missing_itinerary" @selected(request('readiness') === 'missing_itinerary')>No itinerary ({{ $missingItineraryCount }})</option>
                    </select>
                </label>
                <x-ix.owner-filter :staff="$staff" />
            </x-ix.tools>
        @endif

        @if ($trips->isEmpty())
            <x-ix.empty :filtered="$filtered" :clear="route('trips.index')" title="No trips yet">
                <p>Create a trip to set dates, build the itinerary and send a quotation.</p>
                @can('create', \App\Models\Trip::class)
                    <a href="{{ route('trips.create') }}" class="bk-btn is-main">Create your first trip</a>
                @endcan
            </x-ix.empty>
        @else
            <div class="ix-grid is-wide">
                @foreach ($trips as $trip)
                    @php
                        $closed = in_array($trip->status, [\App\Enums\TripStatus::Completed, \App\Enums\TripStatus::Cancelled], true);
                        $start = $trip->start_date;
                        $end = $trip->end_date ?? $start;
                        $days = $start ? (int) today()->diffInDays($start->copy()->startOfDay(), false) : null;
                        $ended = $end && $end->lt(today());
                        $nights = $start && $trip->end_date ? (int) $start->diffInDays($trip->end_date) : null;
                        $countdown = match (true) {
                            $closed => $trip->status->label(),
                            $start === null => 'No dates yet',
                            $ended => 'Dates have passed',
                            $days < 0 => 'Travelling now',
                            $days === 0 => 'Leaves today',
                            $days === 1 => 'Tomorrow',
                            default => "In {$days} days",
                        };
                        $version = $trip->quotation?->latestVersion();
                        $accepted = $trip->quotation?->acceptedVersion();
                        $booking = $trip->activeBooking();
                        $booked = $booking && $booking->status !== \App\Enums\BookingStatus::Cancelled;
                    @endphp
                    <article class="dep-card {{ $closed || $ended ? 'is-past' : '' }}">
                        <div class="dep-top">
                            <span class="dep-date">
                                <span class="dep-day">{{ $start?->format('j') ?? '?' }}</span>
                                <span class="dep-month">{{ $start?->format($start->isCurrentYear() ? 'M' : 'M y') ?? 'Date' }}</span>
                            </span>
                            <span class="dep-trip">
                                <a href="{{ route('trips.show', $trip) }}" class="dep-destination ix-link">{{ $trip->destination }}</a>
                                <span class="dep-who">{{ $trip->customer->name }}@if ($trip->travellers_count), {{ $trip->travellers_count }} {{ Str::plural('traveller', $trip->travellers_count) }}@endif</span>
                            </span>
                            <span class="dep-countdown {{ ! $closed && ! $ended && $days !== null ? ($days < 0 ? 'is-live' : ($days <= 7 ? 'is-near' : '')) : '' }}">{{ $countdown }}</span>
                        </div>
                        <div class="dep-checks">
                            <span class="dep-check {{ $trip->itinerary ? 'is-ok' : ($closed ? '' : 'is-open') }}">
                                <span class="dep-label">Itinerary</span>
                                <span class="dep-value">{{ $trip->itinerary ? 'Ready' : ($closed ? 'None' : 'Not started') }}</span>
                            </span>
                            <span class="dep-check {{ $accepted ? 'is-ok' : '' }}">
                                <span class="dep-label">Quotation</span>
                                <span class="dep-value">{{ $accepted ? 'Accepted' : ($version?->status->label() ?? 'None yet') }}</span>
                            </span>
                            <span class="dep-check {{ $booked ? 'is-ok' : ($closed ? '' : 'is-open') }}">
                                <span class="dep-label">Booking</span>
                                <span class="dep-value">{{ $booking ? $booking->status->label() : 'Not booked' }}</span>
                            </span>
                            <span class="dep-check">
                                <span class="dep-label">Length</span>
                                <span class="dep-value">{{ $nights === null ? 'Not set' : ($nights === 0 ? 'Day trip' : $nights.' '.Str::plural('night', $nights)) }}</span>
                            </span>
                        </div>
                        <div class="dep-foot">
                            <span class="ix-state hue-{{ $trip->status->badgeColor() }}">{{ $trip->status->label() }}</span>
                            <x-ix.owned :record="$trip" :staff="$staff" />
                            @can('update', $trip)
                                <a href="{{ route('trips.edit', $trip) }}" class="bk-btn is-small ix-above" aria-label="Edit trip to {{ $trip->destination }}">Edit</a>
                            @endcan
                        </div>
                    </article>
                @endforeach
            </div>
            @if ($trips->hasPages()) <div class="ix-pages">{{ $trips->links() }}</div> @endif
        @endif
    </section>
</div>
@endsection
