@extends('layouts.app')

@section('title', 'Receipt')

@section('content')
@php
    $payment = $customerPayment;
    $booking = $payment->booking;
    $customer = $booking->customer;
    $trip = $booking->trip;
    $voided = $payment->isVoided();
    $amount = number_format($payment->amount, 2);
    $whatsApp = $voided ? null : \App\Support\WhatsApp::link($customer->whatsapp ?: $customer->phone,
        "Hello {$customer->name}, we received your payment of {$amount} on {$payment->paid_at->format('j M Y')} for your {$trip->destination} trip. Thank you, {$booking->company->name}");
@endphp

<div class="dash bk">
    <header class="bk-hero">
        <div class="bk-hero-main">
            <div class="bk-hero-title">
                <div class="bk-badges">
                    <span class="dep-countdown">Payment receipt</span>
                    <x-status-badge :color="$voided ? 'red' : 'green'" :label="$voided ? 'Voided' : 'Received'" />
                </div>
                <h2 class="{{ $voided ? 'rcpt-void' : '' }}">{{ $amount }}</h2>
                <p>
                    <a href="{{ route('customers.show', $customer) }}">{{ $customer->name }}</a>
                    &middot; <a href="{{ route('trips.show', $trip) }}">{{ Str::ucfirst($trip->destination) }}</a>
                </p>
                <p class="bk-hero-meta">
                    Paid {{ $payment->paid_at->format('j M Y') }}@if ($payment->creator), recorded by {{ $payment->creator->name }}@endif
                    &middot; <a href="{{ route('bookings.show', $booking) }}">Booking #{{ $booking->number }}</a>
                </p>
            </div>
        </div>
        <div class="bk-actions">
            <a href="{{ route('customer-payments.print', $payment) }}" target="_blank" class="bk-hero-btn is-main">Print</a>
            @if ($whatsApp) <a href="{{ $whatsApp }}" target="_blank" rel="noopener" class="bk-hero-btn">WhatsApp</a> @endif
            <a href="{{ route('bookings.show', $booking) }}" class="bk-hero-btn">Back to booking</a>
        </div>
    </header>

    <section class="dash-panel is-money rcpt" aria-labelledby="receipt-title">
        <x-dash.panel-head id="receipt-title" icon="payments" title="{{ $booking->company->name }}" sub="As printed for the customer" />
        @if ($voided)
            <p class="cust-refund">This payment was voided{{ $payment->voided_at ? ' on '.$payment->voided_at->format('j M Y') : '' }}: {{ $payment->voided_reason ?: 'no reason was noted' }}. It does not count towards the booking.</p>
        @endif
        <div class="inv-lines">
            <p class="inv-line"><span>Received from</span><b>{{ $customer->name }}</b></p>
            <p class="inv-line"><span>Trip</span><b>{{ Str::ucfirst($trip->destination) }}</b></p>
            <p class="inv-line"><span>Date</span><b>{{ $payment->paid_at->format('d M Y') }}</b></p>
            <p class="inv-line"><span>Method</span><b>{{ $payment->method->label() }}</b></p>
            @if ($payment->reference)
                <p class="inv-line"><span>Reference</span><b>{{ $payment->reference }}</b></p>
            @endif
        </div>
        <p class="qt-total"><span>Amount received</span><b class="{{ $voided ? 'rcpt-void' : '' }}">{{ $amount }}</b></p>
        @if ($payment->notes)
            <p class="rcpt-note">{{ $payment->notes }}</p>
        @endif
    </section>
</div>
@endsection
