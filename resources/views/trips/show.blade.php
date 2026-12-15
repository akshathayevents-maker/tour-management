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

    $planned = $days->filter(fn ($day) => $day->items->isNotEmpty())->count();
    $toPlan = max($length ?? 0, $days->count());
    $named = $trip->travellers->count();
    $version = $trip->quotation?->acceptedVersion() ?? $trip->quotation?->latestVersion();
    $live = $trip->bookings->filter->isBillable();
    $cancelledOnly = $live->isEmpty() && $trip->bookings->isNotEmpty();
    $services = $live->flatMap->items->where('status', '!=', \App\Enums\BookingItemStatus::Cancelled);
    $sure = $services->where('status', \App\Enums\BookingItemStatus::Confirmed)->count();
    $due = $live->sum(fn ($booking) => max(0, $booking->amountRemaining()));
    $priced = $live->sum(fn ($booking) => $booking->totalCharged()) > 0;

    // label, value, and whether it is settled (null: not judged)
    $checks = [
        ['Day plan', $planned === 0 ? ($live->isNotEmpty() ? 'Not made, optional' : 'Not started') : ($planned < $toPlan ? "{$planned} of {$toPlan} days planned" : "{$planned} ".Str::plural('day', $planned).' planned'), $planned === 0 && $live->isNotEmpty() ? null : $planned > 0 && $planned >= $toPlan],
        ['Traveller names', $named === 0 ? 'None added' : ($trip->travellers_count > $named ? "{$named} of {$trip->travellers_count} added" : "{$named} added"), $named > 0 && $named >= ($trip->travellers_count ?? 0)],
        ['Quotation', match (true) {
            $version !== null => "V{$version->version_number} ".mb_strtolower($version->isExpired() ? 'Expired' : $version->status->label()),
            $live->isNotEmpty() => 'Not needed',
            default => 'Not made',
        }, match (true) {
            $version?->status === \App\Enums\QuotationVersionStatus::Accepted => true,
            $live->isNotEmpty(), $version?->status === \App\Enums\QuotationVersionStatus::Sent && ! $version->isExpired() => null,
            default => false,
        }],
        ['Booking', $live->isNotEmpty() ? $live->first()->status->label() : ($cancelledOnly ? 'Cancelled' : 'Not booked'), $live->isNotEmpty()],
    ];
    if ($live->isNotEmpty()) {
        $checks[] = ['Suppliers', $services->isEmpty() ? 'None added' : ($sure < $services->count() ? "{$sure} of {$services->count()} confirmed" : 'All confirmed'), $services->isNotEmpty() && $sure === $services->count()];
        $checks[] = ['Customer balance', $due > 0 ? number_format($due, 2).' due' : ($priced ? 'Paid in full' : 'Not priced'), $due > 0 ? false : ($priced ? true : null)];
    }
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

    <x-dash.journey :journey="$journey" />

    <section class="bk-ready" aria-label="What is ready">
        @foreach ($checks as [$label, $value, $ok])
            <div class="dep-check {{ $ok === null ? '' : ($ok ? 'is-ok' : 'is-open') }}">
                <span class="dep-label">{{ $label }}</span>
                <span class="dep-value">{{ $ok ? '✓ ' : '' }}{{ $value }}</span>
            </div>
        @endforeach
    </section>

    <div class="bk-grid">
        <div class="bk-col">
            @include('itineraries._panel')
            @include('travellers._panel')
        </div>
        <div class="bk-col">
            @if ($trip->enquiry) <x-enquiry-wishes :enquiry="$trip->enquiry" /> @endif
            @include('trips._price', ['budget' => $trip->enquiry?->budget])
            @include('follow_ups._panel', ['subjectType' => 'trip', 'subjectId' => $trip->id, 'hideSubject' => true])
            <x-dash.activity-log :activities="$activities" :total="$activityTotal" />
        </div>
    </div>
</div>
@endsection
