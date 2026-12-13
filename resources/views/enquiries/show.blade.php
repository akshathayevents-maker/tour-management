@extends('layouts.app')

@section('title', $enquiry->destination)

@section('content')
@php
    $customer = $enquiry->customer;
    $start = $enquiry->start_date;
    $end = $enquiry->end_date;
    $days = $start && $end ? (int) $start->diffInDays($end) + 1 : null;
    $people = ($enquiry->adults ?? 0) + ($enquiry->children ?? 0);
    $open = $enquiry->status->isOpen();
    $toGo = $start ? (int) today()->diffInDays($start->copy()->startOfDay(), false) : null;
    $whatsApp = \App\Support\WhatsApp::link($customer->whatsapp ?: $customer->phone, "Hello {$customer->name}, about your trip to {$enquiry->destination}:");
    $latest = $trip?->quotation?->latestVersion();
    $live = $trip?->bookings->first(fn ($booking) => $booking->isBillable());
    $price = $live?->totalSellPrice() ?: $latest?->totalSellPrice();
    $overBudget = $enquiry->budget && $price ? $price - (float) $enquiry->budget : null;
    $facts = [
        'Hotel' => $enquiry->hotel_category,
        'Meals' => $enquiry->meal_plan,
        'Transport' => $enquiry->transport_required === null ? null : ($enquiry->transport_required ? 'Needed' : 'Not needed'),
    ];
    $missing = collect([
        'travel dates' => $start, 'number of travellers' => $people, 'budget' => $enquiry->budget,
        'hotel' => $facts['Hotel'], 'meals' => $facts['Meals'], 'transport' => $facts['Transport'],
    ])->filter(fn ($value) => ! $value)->keys();
@endphp

<div class="dash bk">
    <header class="bk-hero">
        <div class="bk-hero-main">
            @if ($start)
                <div class="bk-dates">
                    <div><span class="dep-day">{{ $start->format('j') }}</span><span class="dep-month">{{ $start->format('M Y') }}</span></div>
                    @if ($end && ! $end->isSameDay($start))
                        <span class="bk-dates-to" aria-label="to">&rarr;</span>
                        <div><span class="dep-day">{{ $end->format('j') }}</span><span class="dep-month">{{ $end->format('M Y') }}</span></div>
                    @endif
                </div>
            @endif
            <div class="bk-hero-title">
                <div class="bk-badges">
                    <x-status-badge :color="$enquiry->status->badgeColor()" :label="$enquiry->status->label()" />
                    @if ($open && $toGo !== null)
                        <span class="dep-countdown {{ $toGo <= 7 ? 'is-near' : '' }}">{{ match (true) { $toGo < 0 => 'Travel date has passed', $toGo === 0 => 'Travels today', $toGo === 1 => 'Travels tomorrow', default => "Travels in {$toGo} days" } }}</span>
                    @endif
                </div>
                <h2>{{ $enquiry->destination }}</h2>
                <p>
                    <a href="{{ route('customers.show', $customer) }}">{{ $customer->name }}</a>
                    @if ($customer->phone) &middot; <a href="tel:{{ preg_replace('/[^\d+]/', '', $customer->phone) }}">{{ $customer->phone }}</a> @endif
                    @if ($otherTrips) &middot; {{ $otherTrips }} other {{ Str::plural('trip', $otherTrips) }} booked with you @endif
                </p>
                @unless ($start)
                    <p>{{ $enquiry->travel_month ? $enquiry->travel_month->format('F Y').', dates not fixed' : 'Travel dates not known yet' }}</p>
                @endunless
                <p class="bk-hero-meta">
                    Enquiry #{{ $enquiry->id }} &middot; Asked {{ $enquiry->created_at->format('j M Y') }}
                    @if ($enquiry->lead) &middot; <a href="{{ route('leads.show', $enquiry->lead) }}">Came from a lead</a> @endif
                </p>
            </div>
        </div>
        <div class="bk-actions">
            @if ($trip) <a href="{{ route('trips.show', $trip) }}" class="bk-hero-btn is-main">View trip</a> @endif
            @if ($supplierCheck) <a href="{{ $supplierCheck }}" class="bk-hero-btn">Check suppliers</a> @endif
            @if ($whatsApp) <a href="{{ $whatsApp }}" target="_blank" rel="noopener" class="bk-hero-btn">WhatsApp</a> @endif
            <a href="{{ route('enquiries.edit', $enquiry) }}" class="bk-hero-btn">Edit</a>
            @if ($open)
                <details class="bk-fold" @if ($errors->has('lost_reason')) open @endif>
                    <summary class="bk-hero-btn is-danger">Mark as lost</summary>
                    <form method="POST" action="{{ route('enquiries.lost', $enquiry) }}" class="bk-cancel">
                        @csrf @method('PATCH')
                        <label class="bk-label">Why was it lost?
                            <input name="lost_reason" value="{{ old('lost_reason') }}" required maxlength="2000" placeholder="Price, dates, chose another agency" class="bk-input">
                        </label>
                        <button type="submit" class="bk-btn is-danger">Confirm lost</button>
                    </form>
                </details>
            @endif
        </div>
        @if ($enquiry->notes) <p class="cust-note"><b>Note</b> {{ $enquiry->notes }}</p> @endif
    </header>

    <x-owner-bar :record="$enquiry" type="enquiry" />

    <x-dash.journey :journey="$journey" />

    <dl class="cust-stats">
        <div class="hue-blue">
            <dt>How long</dt>
            <dd class="{{ $days ? '' : 'is-text' }}">{{ $days ? $days.' '.Str::plural('day', $days) : 'Not known' }}</dd>
            <dd class="cust-sub">{{ $days ? ($days > 1 ? ($days - 1).' '.Str::plural('night', $days - 1) : 'Day trip') : ($start ? 'Return date not set' : 'Ask for the dates') }}</dd>
        </div>
        <div class="hue-navy">
            <dt>Travellers</dt>
            <dd class="{{ $people ? '' : 'is-text' }}">{{ $people ?: 'Not known' }}</dd>
            <dd class="cust-sub">{{ $people ? collect([$enquiry->adults ? $enquiry->adults.' '.Str::plural('adult', $enquiry->adults) : null, $enquiry->children ? $enquiry->children.' '.Str::plural('child', $enquiry->children) : null])->filter()->join(', ') : 'Ask how many people' }}</dd>
        </div>
        <div class="hue-green">
            <dt>Their budget</dt>
            <dd class="{{ $enquiry->budget ? '' : 'is-text' }}">{{ $enquiry->budget ? number_format($enquiry->budget, 0) : 'Not known' }}</dd>
            <dd class="cust-sub">{{ $enquiry->budget ? ($people > 1 ? number_format($enquiry->budget / $people, 0).' per person' : 'For the whole trip') : 'Ask what they plan to spend' }}</dd>
        </div>
        <div class="{{ $overBudget > 0 ? 'hue-red' : 'hue-purple' }}">
            <dt>{{ $live ? 'Booked for' : 'Your price' }}</dt>
            <dd class="{{ $price ? '' : 'is-text' }}">{{ $price ? number_format($price, 0) : 'Not priced' }}</dd>
            <dd class="cust-sub">{{ match (true) { ! $price => 'No quotation yet', $overBudget === null => $live ? 'Booking #'.$live->id : "Quotation V{$latest->version_number}", $overBudget > 0 => number_format($overBudget, 0).' over budget', default => 'Within budget' } }}</dd>
        </div>
    </dl>

    <div class="bk-grid">
        <div class="bk-col">
            <section class="dash-panel is-opportunities" aria-labelledby="wants-title">
                <x-dash.panel-head id="wants-title" icon="opportunities" title="What they want"
                    :sub="$missing->isEmpty() ? 'All details collected' : ($open ? 'Still to ask: '.$missing->join(', ', ' and ') : null)">
                    @if ($open && $missing->isNotEmpty()) <a href="{{ route('enquiries.edit', $enquiry) }}" class="dash-link">Add details</a> @endif
                </x-dash.panel-head>
                <dl class="want-facts">
                    @foreach ($facts as $label => $value)
                        <div class="{{ $value ? '' : 'is-missing' }}">
                            <dt>{{ $label }}</dt>
                            <dd>{{ $value ? Str::ucfirst($value) : ($open ? 'Not asked yet' : 'Not noted') }}</dd>
                        </div>
                    @endforeach
                </dl>
            </section>

            @if ($trip)
                @php
                    $planned = $trip->itinerary?->days->filter(fn ($day) => $day->items->isNotEmpty())->count() ?? 0;
                    $tripDays = $trip->start_date && $trip->end_date ? (int) $trip->start_date->diffInDays($trip->end_date) + 1 : $trip->itinerary?->days->count();
                @endphp
                <section class="dash-panel is-departures" aria-labelledby="trip-title">
                    <x-dash.panel-head id="trip-title" icon="departures" title="The trip you planned">
                        <a href="{{ route('trips.show', $trip) }}" class="dash-link">Open</a>
                    </x-dash.panel-head>
                    <dl class="want-facts">
                        <div><dt>Destination</dt><dd>{{ Str::ucfirst($trip->destination) }}</dd></div>
                        <div class="{{ $trip->start_date ? '' : 'is-missing' }}"><dt>Dates</dt><dd>{{ $trip->start_date ? $trip->start_date->format('j M Y').($trip->end_date ? ' to '.$trip->end_date->format('j M Y') : '') : 'Not set' }}</dd></div>
                        <div class="{{ $planned ? '' : 'is-missing' }}"><dt>Day plan</dt><dd>{{ $planned ? ($tripDays > $planned ? "{$planned} of {$tripDays} days planned" : $planned.' '.Str::plural('day', $planned).' planned') : 'Not started' }}</dd></div>
                        <div class="{{ $trip->travellers->isEmpty() ? 'is-missing' : '' }}"><dt>Traveller names</dt><dd>{{ $trip->travellers->isEmpty() ? 'None added' : $trip->travellers->count().($trip->travellers_count > $trip->travellers->count() ? " of {$trip->travellers_count}" : '').' added' }}</dd></div>
                    </dl>
                </section>
            @endif

            <x-dash.activity-log :activities="$activities" :total="$activityTotal" />
        </div>

        <div class="bk-col">
            @if ($trip) @include('trips._price', ['budget' => $enquiry->budget]) @endif
            @include('follow_ups._panel', ['subjectType' => 'enquiry', 'subjectId' => $enquiry->id, 'hideSubject' => true])
        </div>
    </div>
</div>
@endsection
