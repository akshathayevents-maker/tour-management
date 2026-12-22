@extends('layouts.app')

@section('title', $invoice->invoice_number)

@section('content')
@php
    $booking = $invoice->booking;
    $customer = $booking->customer;
    $trip = $booking->trip;
    $cancelled = $invoice->isCancelled();
    $tax = (float) $invoice->tax_amount;
    $paid = $booking->totalPaid();
    $due = $booking->isBillable() ? $booking->amountRemaining() : 0.0;
    $bookingPrice = $booking->totalSellPrice();
    // An invoice keeps the prices of the day it was issued.
    $outdated = ! $cancelled && $booking->isBillable() && abs($bookingPrice - (float) $invoice->subtotal) >= 0.01;
    $others = $booking->invoices->where('id', '!=', $invoice->id);
    $otherIssued = $others->reject->isCancelled()->count();
    $payments = $booking->payments->sortByDesc('paid_at');
    $whatsApp = $cancelled ? null : \App\Support\WhatsApp::link($customer->whatsapp ?: $customer->phone,
        "Hello {$customer->name}, invoice {$invoice->invoice_number} for your {$trip->destination} trip is ".number_format($invoice->total, 2).'. Thank you, '.$booking->company->name);
    [$title, $text] = match (true) {
        $cancelled => ['This invoice was cancelled', collect([$invoice->cancellation_reason ?: 'No reason was noted.', $invoice->creditNote ? 'Credit note '.$invoice->creditNote->credit_note_number.' reverses it.' : null, 'You can issue a new one from the booking.'])->filter()->join(' ')],
        ! $booking->isBillable() => ['The booking was cancelled', 'This invoice is still active. Cancel it if the customer does not have to pay.'],
        $outdated => ['The booking price has changed', 'It is '.number_format($bookingPrice, 2).' now, but this invoice was made for '.number_format($invoice->subtotal, 2).'. Cancel this one and issue a new one from the booking.'],
        $due > 0 => [number_format($due, 2).' still to collect', 'Payments are added on the booking.'],
        $due < 0 => ['Paid '.number_format(abs($due), 2).' too much', 'Check the payments on the booking.'],
        default => ['Paid in full', 'Nothing more to collect on this booking.'],
    };
@endphp

<div class="dash bk">
    <header class="bk-hero">
        <div class="bk-hero-main">
            <div class="bk-hero-title">
                <div class="bk-badges">
                    <span class="dep-countdown">Invoice</span>
                    <x-status-badge :color="$invoice->status->badgeColor()" :label="$invoice->status->label()" />
                </div>
                <h2>{{ $invoice->invoice_number }}</h2>
                <p>
                    <a href="{{ route('customers.show', $customer) }}">{{ $customer->name }}</a>
                    @if ($customer->phone) &middot; <a href="tel:{{ preg_replace('/[^\d+]/', '', $customer->phone) }}">{{ $customer->phone }}</a> @endif
                    &middot; <a href="{{ route('trips.show', $trip) }}">{{ Str::ucfirst($trip->destination) }}</a>
                </p>
                <p class="bk-hero-meta">
                    Issued {{ $invoice->issued_at->format('j M Y') }}@if ($invoice->creator) by {{ $invoice->creator->name }}@endif
                    &middot; <a href="{{ route('bookings.show', $booking) }}">Booking #{{ $booking->number }}</a>
                    @if ($cancelled && $invoice->cancelled_at) &middot; Cancelled {{ $invoice->cancelled_at->format('j M Y') }} @endif
                </p>
            </div>
        </div>
        <div class="bk-actions">
            <a href="{{ route('invoices.print', $invoice) }}" target="_blank" class="bk-hero-btn is-main">Print</a>
            @if ($whatsApp) <a href="{{ $whatsApp }}" target="_blank" rel="noopener" class="bk-hero-btn">WhatsApp</a> @endif
            @if ($invoice->creditNote)
                <a href="{{ route('credit-notes.show', $invoice->creditNote) }}" target="_blank" class="bk-hero-btn">Credit note {{ $invoice->creditNote->credit_note_number }}</a>
            @endif
            @unless ($cancelled)
                <details class="bk-fold" @if ($errors->has('cancellation_reason')) open @endif>
                    <summary class="bk-hero-btn is-danger">Cancel invoice</summary>
                    <form method="POST" action="{{ route('invoices.cancel', $invoice) }}" class="bk-cancel">
                        @csrf
                        <label class="bk-label">Reason (optional)
                            <input name="cancellation_reason" value="{{ old('cancellation_reason') }}" maxlength="500" class="bk-input">
                        </label>
                        @if ($invoice->isGst())
                            <p class="fm-note">A credit note for the full {{ number_format($invoice->total, 2) }} is issued with it, as GST needs.</p>
                        @endif
                        <button type="submit" class="bk-btn is-danger">Confirm cancellation</button>
                    </form>
                </details>
            @endunless
        </div>
    </header>

    <section class="journey is-single" aria-label="What to do next">
        <div class="journey-next">
            <div class="bk-pay-main">
                <b>{{ $title }}</b>
                <p>{{ $text }}</p>
            </div>
            <a href="{{ route('bookings.show', $booking) }}" class="bk-btn is-main">Open booking</a>
        </div>
    </section>

    <dl class="cust-stats">
        <div class="{{ $cancelled ? 'hue-slate' : 'hue-purple' }}">
            <dt>Invoice total</dt>
            <dd>{{ number_format($invoice->total, 2) }}</dd>
            <dd class="cust-sub">{{ $tax > 0 ? 'Includes '.number_format($tax, 2).' tax' : 'No tax added' }}</dd>
        </div>
        <div class="hue-navy">
            <dt>Booking price now</dt>
            <dd>{{ number_format($bookingPrice, 2) }}</dd>
            <dd class="cust-sub">{{ $outdated ? 'Changed since this invoice' : ($booking->taxAmount() > 0 ? 'Plus '.number_format($booking->taxAmount(), 2).' tax' : 'No tax added') }}</dd>
        </div>
        <div class="hue-green">
            <dt>Paid on the booking</dt>
            <dd>{{ number_format($paid, 2) }}</dd>
            <dd class="cust-sub">{{ $payments->reject->isVoided()->count() }} {{ Str::plural('payment', $payments->reject->isVoided()->count()) }}</dd>
        </div>
        <div class="{{ $due > 0 ? 'hue-red' : 'hue-slate' }}">
            <dt>Still due</dt>
            <dd>{{ number_format(max(0, $due), 2) }}</dd>
            <dd class="cust-sub">{{ $due > 0 ? ($booking->taxAmount() > 0 ? 'Tax included' : 'On this booking') : 'Nothing to collect' }}</dd>
        </div>
    </dl>

    <div class="bk-grid">
        <div class="bk-col">
            <section class="dash-panel is-invoices {{ $cancelled ? 'inv-off' : '' }}" aria-labelledby="billed-title">
                <x-dash.panel-head id="billed-title" icon="bookings" title="What was billed"
                    :sub="$invoice->lineItems->count().' '.Str::plural('service', $invoice->lineItems->count()).', as printed for the customer'" />
                <dl class="want-facts">
                    <div><dt>From</dt><dd>{{ $booking->company->name }}@if ($invoice->company_gstin)<br><small>GST {{ $invoice->company_gstin }}</small>@endif</dd></div>
                    <div><dt>Billed to</dt><dd>{{ $invoice->customer_name_snapshot }}
                        @if ($invoice->customer_gstin)<br><small>GST {{ $invoice->customer_gstin }}</small>@endif
                        @if ($invoice->billing_address_snapshot)<br><small>{{ $invoice->billing_address_snapshot }}</small>@endif</dd></div>
                    <div><dt>Trip</dt><dd>{{ Str::ucfirst($trip->destination) }}</dd></div>
                    @if ($invoice->isGst())
                        <div><dt>Place of supply</dt><dd>{{ \App\Support\Gst::stateLabel($invoice->place_of_supply) ?? 'Not given' }}</dd></div>
                        <div><dt>SAC</dt><dd>{{ $invoice->sac_code }}</dd></div>
                    @endif
                </dl>
                <div class="inv-lines">
                    @foreach ($invoice->lineItems as $line)
                        <p class="inv-line"><span>{{ $line->description }}</span><b>{{ number_format($line->amount, 2) }}</b></p>
                    @endforeach
                    <p class="inv-line is-sum"><span>Subtotal</span><b>{{ number_format($invoice->subtotal, 2) }}</b></p>
                    @foreach ($invoice->taxLines() as [$taxLabel, $taxValue])
                        <p class="inv-line is-sum"><span>{{ $taxLabel }}</span><b>{{ number_format($taxValue, 2) }}</b></p>
                    @endforeach
                </div>
                <p class="qt-total"><span>Total</span><b>{{ number_format($invoice->total, 2) }}</b></p>
            </section>
        </div>

        <div class="bk-col">
            <section class="dash-panel is-money" aria-labelledby="payments-title">
                <x-dash.panel-head id="payments-title" icon="payments" title="Payments on this booking" />
                @if ($payments->isEmpty())
                    <p class="dash-none">No payments yet.</p>
                @else
                    <div class="cust-scroll">
                        @foreach ($payments as $payment)
                            <div class="cust-row {{ $payment->isVoided() ? 'is-void' : '' }}">
                                <span class="bk-pay-main">
                                    <span class="desk-title">{{ $payment->paid_at->format('j M Y') }}</span>
                                    <span class="desk-context">{{ collect([$payment->method?->label(), $payment->reference, $payment->isVoided() ? 'Voided' : null])->filter()->join(' · ') }}</span>
                                </span>
                                <b class="bk-amount">{{ number_format($payment->amount, 2) }}</b>
                            </div>
                        @endforeach
                    </div>
                @endif
            </section>

            @if ($others->isNotEmpty())
                <section class="dash-panel is-neutral" aria-labelledby="others-title">
                    <x-dash.panel-head id="others-title" icon="bookings" title="Other invoices" :sub="$others->count().' more for this booking'" />
                    @if (! $cancelled && $otherIssued)
                        <p class="cust-refund">This booking has {{ $otherIssued + 1 }} active invoices. Cancel the ones you do not need.</p>
                    @endif
                    <div class="cust-scroll">
                        @foreach ($others as $other)
                            <a href="{{ route('invoices.show', $other) }}" class="cust-row">
                                <span class="bk-pay-main">
                                    <span class="desk-title">{{ $other->invoice_number }}</span>
                                    <span class="desk-context">{{ $other->issued_at->format('j M Y') }}</span>
                                </span>
                                <b class="bk-amount">{{ number_format($other->total, 2) }}</b>
                                <x-status-badge :color="$other->status->badgeColor()" :label="$other->status->label()" />
                            </a>
                        @endforeach
                    </div>
                </section>
            @endif
        </div>
    </div>
</div>
@endsection
