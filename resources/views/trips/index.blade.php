@extends('layouts.app')

@section('title', 'Trips')

@section('content')
@inject('ownership', 'App\Services\OwnershipService')
@php
    $staff = $ownership->staff();
    $keys = ['q', 'status', 'show', 'owner'];
    $link = fn (array $query) => route('trips.index', array_filter([...request()->only($keys), ...$query]));
    $filtered = request()->anyFilled($keys);
@endphp

<div class="dash bk">
    <x-ix.head title="Trips">
        @if ($totalTrips === 0)
            Every trip, from the first dates to the day they come back: hotels, cabs, prices and payments.
        @else
            <strong>{{ number_format($activeTrips) }}</strong> in progress.
            @if ($counts['departing_soon'] > 0)
                <strong>{{ number_format($counts['departing_soon']) }}</strong> {{ $counts['departing_soon'] === 1 ? 'leaves' : 'leave' }} in the next 7 days.
            @else
                Nobody leaves in the next 7 days.
            @endif
            @if ($outstandingBalanceCount > 0)
                <strong>{{ number_format($outstandingBalanceTotal, 0) }}</strong> still to collect from {{ number_format($outstandingBalanceCount) }} {{ Str::plural('trip', $outstandingBalanceCount) }}.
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
            :title="$attentionTotal === 0 ? 'Nothing waiting on you' : 'Needs your attention ('.$attentionTotal.')'"
            :sub="$attentionTotal === 0 ? 'No money owed and no overdue follow-ups.' : 'Customers who still owe you, largest first, then overdue follow-ups'">
            @if ($attentionTotal > $attentionShown)
                <span class="desk-hint">Showing {{ $attentionShown }} of {{ number_format($attentionTotal) }}</span>
            @endif
        </x-dash.panel-head>
        @if ($attentionItems->isNotEmpty())
            <ul class="desk-list ix-attention">
                @foreach ($attentionItems as $row)
                    @php $trip = $row['trip']; $owes = $row['type'] === 'owes'; $start = $trip->start_date; @endphp
                    <li class="desk-row is-plain relative {{ $owes && ! ($start && $start->lte(today())) ? 'is-soon' : 'is-late' }}">
                        <span><span class="ix-tag {{ $owes ? 'hue-amber' : 'hue-red' }}">{{ $owes ? 'Collect' : 'Follow-up' }}</span></span>
                        <span class="desk-main">
                            <a href="{{ route('trips.show', $trip) }}" class="desk-title ix-link">{{ $trip->customer->name }}, {{ $trip->destination }}</a>
                            <span class="desk-context">{{ $owes ? number_format($row['booking']->totalPaid(), 0).' of '.number_format($row['booking']->totalCharged(), 0).' paid' : ($row['followUp']->reason ?: 'Overdue follow-up, no reason noted') }}</span>
                        </span>
                        <span class="desk-when desk-relative">
                            @if (! $owes)
                                {{ $row['followUp']->due_at->diffForHumans(null, true) }} late
                            @elseif (! $start)
                                Dates not set
                            @else
                                {{ $start->lt(today()) ? 'Left' : 'Leaves' }} {{ $start->isToday() ? 'today' : $start->format('j M Y') }}
                            @endif
                        </span>
                        @if ($owes) <span class="desk-amount">{{ number_format($row['booking']->amountRemaining(), 0) }}</span> @endif
                        <span class="desk-go" aria-hidden="true">&rsaquo;</span>
                    </li>
                @endforeach
            </ul>
            @if ($owingCount > 8)
                <div class="desk-more"><a href="{{ route('trips.index', ['show' => 'owes']) }}">See all {{ number_format($owingCount) }} trips that still owe you</a></div>
            @endif
        @endif
    </section>

    <section class="dash-panel is-departures" aria-labelledby="trip-list">
        <x-dash.panel-head id="trip-list" icon="departures" title="{{ $filtered ? 'Matching trips' : 'All trips' }}"
            :sub="$trips->total() > 0 ? 'Showing '.$trips->firstItem().' to '.$trips->lastItem().' of '.number_format($trips->total()).', next to leave first' : null">
            <a href="{{ route('supplier-calendar') }}" class="dash-link">Open calendar</a>
        </x-dash.panel-head>

        @if ($totalTrips > 0)
            <x-ix.tools :action="route('trips.index')" placeholder="Customer, phone, destination or number" :keep="['status']" :filters="['show', 'owner']">
                <label class="bk-label">Show
                    <select name="show" class="bk-input" data-auto-submit>
                        <option value="">Every trip</option>
                        <option value="owes" @selected(request('show') === 'owes')>Customer still owes ({{ $counts['owes'] }})</option>
                        <option value="to_confirm" @selected(request('show') === 'to_confirm')>Waiting on suppliers ({{ $counts['to_confirm'] }})</option>
                        <option value="not_booked" @selected(request('show') === 'not_booked')>Not booked yet ({{ $counts['not_booked'] }})</option>
                        <option value="departing_soon" @selected(request('show') === 'departing_soon')>Leaving in 7 days ({{ $counts['departing_soon'] }})</option>
                        <option value="customer_answered" @selected(request('show') === 'customer_answered')>Answered a quotation ({{ $counts['customer_answered'] }})</option>
                    </select>
                </label>
                <x-ix.owner-filter :staff="$staff" />
            </x-ix.tools>
        @endif

        @if ($trips->isEmpty())
            <x-ix.empty :filtered="$filtered" :clear="route('trips.index')" title="No trips yet">
                <p>Start a trip from an enquiry, or create one here. Hotels, cabs, prices and payments are all added on the trip page.</p>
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
                        $booking = $trip->bookings->first(fn ($b) => $b->isBillable());
                        $services = $booking?->items->reject(fn ($i) => $i->status === \App\Enums\BookingItemStatus::Cancelled) ?? collect();
                        $sure = $services->where('status', \App\Enums\BookingItemStatus::Confirmed)->count();
                        $charged = $booking?->totalCharged() ?? 0;
                        $owes = $booking?->amountRemaining() ?? 0;
                        $quoted = $trip->quotation?->latestVersion();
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
                            <span class="dep-check {{ $booking ? 'is-ok' : ($closed ? '' : 'is-open') }}">
                                <span class="dep-label">Booked</span>
                                <span class="dep-value">{{ $booking ? 'Yes, #'.$booking->number : ($quoted ? 'Quotation '.mb_strtolower($quoted->status->label()) : 'Not yet') }}</span>
                            </span>
                            <span class="dep-check {{ $services->isEmpty() ? '' : ($sure === $services->count() ? 'is-ok' : ($closed ? '' : 'is-open')) }}">
                                <span class="dep-label">Suppliers</span>
                                <span class="dep-value">{{ $services->isEmpty() ? 'None yet' : ($sure === $services->count() ? 'All confirmed' : "{$sure} of {$services->count()} confirmed") }}</span>
                            </span>
                            <span class="dep-check {{ $charged <= 0 ? '' : ($owes > 0 ? 'is-open' : 'is-ok') }}">
                                <span class="dep-label">Customer paid</span>
                                <span class="dep-value">
                                    @if ($charged <= 0) No price yet
                                    @elseif ($owes > 0) {{ number_format($booking->totalPaid(), 0) }} of {{ number_format($charged, 0) }}
                                    @else In full
                                    @endif
                                </span>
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
