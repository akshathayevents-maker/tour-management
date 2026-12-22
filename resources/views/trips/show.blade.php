@extends('layouts.app')

@section('title', $trip->destination)

@section('content')
@php
    $customer = $trip->customer;
    $start = $trip->start_date;
    $end = $trip->end_date;
    $days = $trip->itinerary?->days ?? collect();
    $length = $start && $end ? (int) $start->diffInDays($end) + 1 : null;
    $toGo = $stage === 'upcoming' ? (int) today()->diffInDays($start->copy()->startOfDay(), false) : null;
    $whatsApp = \App\Support\WhatsApp::link($customer->whatsapp ?: $customer->phone, "Hello {$customer->name}, about your trip to {$trip->destination}:");

    $live = $trip->bookings->filter->isBillable();
    $cancelledOnly = $live->isEmpty() && $trip->bookings->isNotEmpty();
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
                    @unless ($stage === 'now') <x-status-badge :color="$trip->status->badgeColor()" :label="$trip->status->label()" /> @endunless
                    @if ($stage === 'now')
                        <span class="dep-countdown is-live">Travelling now</span>
                    @elseif ($toGo !== null)
                        <span class="dep-countdown {{ $toGo <= 7 ? 'is-near' : '' }}">{{ $toGo === 1 ? 'Leaves tomorrow' : "Leaves in {$toGo} days" }}</span>
                    @endif
                </div>
                <h2>{{ $trip->destination }}</h2>
                <p>
                    <a href="{{ route('customers.show', $customer) }}">{{ $customer->name }}</a>
                    @if ($customer->phone) &middot; <a href="tel:{{ preg_replace('/[^\d+]/', '', $customer->phone) }}">{{ $customer->phone }}</a> @endif
                </p>
                <p>
                    {{ collect([
                        $start ? null : 'Travel dates not set',
                        $length ? $length.' '.Str::plural('day', $length) : null,
                        $trip->travellers_count ? $trip->travellers_count.' '.Str::plural('traveller', $trip->travellers_count) : 'Number of travellers not set',
                    ])->filter()->join(' · ') }}
                </p>
                <p class="bk-hero-meta">
                    Trip #{{ $trip->number }} &middot; Planned {{ $trip->created_at->format('j M Y') }}
                    @if ($trip->enquiry) &middot; <a href="{{ route('enquiries.show', $trip->enquiry) }}">From their enquiry</a> @endif
                </p>
            </div>
        </div>
        <div class="bk-actions">
            @if ($days->isNotEmpty()) <a href="{{ route('trips.itinerary.print', $trip) }}" target="_blank" class="bk-hero-btn">Print day plan</a> @endif
            @if ($supplierCheck) <a href="{{ $supplierCheck }}" class="bk-hero-btn">Check suppliers</a> @endif
            @if ($whatsApp) <a href="{{ $whatsApp }}" target="_blank" rel="noopener" class="bk-hero-btn">WhatsApp</a> @endif
            <a href="{{ route('trips.copy.create', $trip) }}" class="bk-hero-btn">Copy this trip</a>
            <a href="{{ route('trips.edit', $trip) }}" class="bk-hero-btn">Edit trip</a>
        </div>
        @if ($trip->enquiry?->notes) <p class="cust-note"><b>They asked</b> {{ $trip->enquiry->notes }}</p> @endif
    </header>

    <x-owner-bar :record="$trip" type="trip" />

    {{-- Not booked yet: one button starts it, and everything else happens on this same page. --}}
    @php
        $closed = in_array($trip->status, [\App\Enums\TripStatus::Cancelled, \App\Enums\TripStatus::Completed], true);
        $accepted = $trip->quotation?->acceptedVersion();
    @endphp
    @unless ($closed)
        <section class="next start-trip" aria-labelledby="start-title">
            <p class="next-label">{{ $cancelledOnly ? 'The booking was cancelled' : 'Not booked yet' }}</p>
            <h3 id="start-title" class="next-title">{{ $cancelledOnly ? 'Book again if they still want to go' : 'Start booking when they say yes' }}</h3>
            <p class="next-why">You add the hotel, cab, prices and payments right here on this page. Nothing is sent to anyone.</p>
            <div class="next-acts">
                @if ($accepted)
                    <form method="POST" action="{{ route('quotation-versions.booking.store', $accepted) }}">
                        @csrf
                        <button type="submit" class="bk-btn is-main is-big">Start booking with quotation V{{ $accepted->version_number }}</button>
                    </form>
                @elseif ($trip->enquiry)
                    <a href="{{ route('enquiries.book', $trip->enquiry) }}" class="bk-btn is-main is-big">Start booking</a>
                @else
                    <form method="POST" action="{{ route('bookings.store') }}">
                        @csrf
                        <input type="hidden" name="customer_id" value="{{ $trip->customer_id }}">
                        <input type="hidden" name="trip_id" value="{{ $trip->id }}">
                        <button type="submit" class="bk-btn is-main is-big">Start booking</button>
                    </form>
                @endif
                @unless ($trip->quotation)
                    <form method="POST" action="{{ route('trips.quotation.store', $trip) }}">
                        @csrf
                        <button type="submit" class="bk-btn">Or send them a price first</button>
                    </form>
                @endunless
            </div>
        </section>
    @endunless

    <div class="bk-grid">
        <div class="bk-col">
            @include('itineraries._panel')
            @include('travellers._panel')
            @include('trip_documents._panel')
        </div>
        <div class="bk-col">
            @if ($trip->enquiry) <x-enquiry-wishes :enquiry="$trip->enquiry" /> @endif
            @if ($trip->quotation || $trip->bookings->isNotEmpty())
                @include('trips._price', ['budget' => $trip->enquiry?->budget])
            @endif
            @include('follow_ups._panel', ['subjectType' => 'trip', 'subjectId' => $trip->id, 'hideSubject' => true])
            <x-dash.activity-log :activities="$activities" :total="$activityTotal" />
        </div>
    </div>
</div>
@endsection
