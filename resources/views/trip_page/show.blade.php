{{-- Everything the customer needs for a booked trip. $back is set only for the staff preview.
     Never show costs, supplier payments, staff notes or document numbers here. --}}
@php
    use App\Enums\BookingItemStatus;
    use App\Enums\BookingStatus;
    use App\Support\WhatsApp;

    $trip = $booking->trip;
    $company = $booking->company;
    $cancelled = $booking->status === BookingStatus::Cancelled;
    $days = $trip->itinerary?->days ?? collect();
    $vouchers = $booking->voucherItems();
    $waiting = $booking->status === BookingStatus::Confirmed
        ? $booking->items->whereNotIn('status', [BookingItemStatus::Confirmed, BookingItemStatus::Cancelled])
        : collect();

    $total = $booking->totalCharged();
    $paid = $booking->totalPaid();
    $left = $booking->amountRemaining();
    $plan = $booking->paymentPlan();
    $payments = $booking->payments->whereNull('voided_at');
    $showMoney = $total > 0 || $payments->isNotEmpty();
    // Pay the next agreed amount, or everything left when no dates were agreed.
    $payNow = $left > 0 ? min($left, $booking->nextPaymentDue()['open'] ?? $left) : 0;
    $upi = $payNow > 0 ? \App\Support\Upi::forBooking($booking, $payNow) : null;

    $parts = collect([
        'plan' => $days->isNotEmpty() ? 'Day plan' : null,
        'vouchers' => $vouchers->isNotEmpty() || $waiting->isNotEmpty() ? 'Vouchers' : null,
        'payments' => $showMoney ? 'Payments' : null,
    ])->filter();
    $dates = match (true) {
        ! $trip->start_date => 'To be decided',
        ! $trip->end_date || $trip->end_date->isSameDay($trip->start_date) => $trip->start_date->format('j M Y'),
        default => $trip->start_date->format('j M').' to '.$trip->end_date->format('j M Y'),
    };
    $help = $back ? null : WhatsApp::link($company->phone, "Hello {$company->name}, about my {$trip->destination} trip (booking #{$booking->number}): ");
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ $trip->destination }} trip with {{ $company->name }}</title>
    <meta property="og:title" content="Your {{ $trip->destination }} trip">
    <meta property="og:description" content="From {{ $company->name }}">
    @vite(['resources/css/app.css', 'resources/js/print.js'])
</head>
<body class="qp">
    <main class="qp-page vc-page">
        @if ($back) <p class="vc-back"><a href="{{ $back }}">Back to booking</a></p> @endif
        <header class="qp-head">
            <p class="qp-company">{{ $company->name }}</p>
            <h1>{{ $trip->destination }}</h1>
            <p>Trip for {{ $booking->customer->name }}</p>
        </header>

        @if ($cancelled)
            <p class="qp-notice is-old">This booking was cancelled. Please contact {{ $company->name }} if you have a question.</p>
        @else
            <dl class="qp-facts">
                <div><dt>Travel dates</dt><dd>{{ $dates }}</dd></div>
                @if ($trip->travellers_count) <div><dt>Travellers</dt><dd>{{ $trip->travellers_count }}</dd></div> @endif
                <div><dt>Booking number</dt><dd>{{ $booking->id }}</dd></div>
            </dl>

            @if ($parts->isEmpty())
                <p class="qp-notice is-old">{{ $company->name }} is still preparing your trip. Please check this page again later.</p>
            @elseif ($parts->count() > 1)
                <nav class="tp-links" aria-label="On this page">
                    @foreach ($parts as $id => $label) <a href="#{{ $id }}">{{ $label }}</a> @endforeach
                </nav>
            @endif

            @if ($parts->has('plan'))
                <section class="tp-part" id="plan" aria-labelledby="plan-title">
                    <h2 id="plan-title">Day plan</h2>
                    @if ($trip->itinerary->notes) <p class="tp-text">{{ $trip->itinerary->notes }}</p> @endif
                    @foreach ($days as $day)
                        @php $date = $day->date ?? $trip->start_date?->copy()->addDays($day->day_number - 1); @endphp
                        <article class="tp-day {{ $day->items->whereNotNull('time')->isEmpty() ? 'is-timeless' : '' }}">
                            <h3>Day {{ $day->day_number }}{{ $day->destination ? ': '.$day->destination : '' }} @if ($date) <span>{{ $date->format('D, j M') }}</span> @endif</h3>
                            @if ($day->notes) <p class="tp-text">{{ $day->notes }}</p> @endif
                            @if ($day->items->isNotEmpty())
                                <ul>
                                    @foreach ($day->items as $item)
                                        <li>
                                            @if ($item->time) <time datetime="{{ substr($item->time, 0, 5) }}">{{ \Illuminate\Support\Carbon::parse($item->time)->format('g:i A') }}</time> @endif
                                            <div>{{ $item->title }}@if ($item->notes)<p class="tp-small">{{ $item->notes }}</p>@endif</div>
                                        </li>
                                    @endforeach
                                </ul>
                            @elseif (! $day->notes)
                                <p class="tp-small">Nothing planned yet.</p>
                            @endif
                        </article>
                    @endforeach
                </section>
            @endif

            @if ($parts->has('vouchers'))
                <section class="tp-part tp-vouchers" id="vouchers" aria-labelledby="vouchers-title">
                    <h2 id="vouchers-title">Vouchers</h2>
                    @if ($vouchers->isNotEmpty()) <p class="tp-small">Show these at each hotel, pickup and activity.</p> @endif
                    @foreach ($vouchers as $item)
                        @include('vouchers._card')
                    @endforeach
                    @if ($waiting->isNotEmpty())
                        <div class="tp-wait"><b>Still being arranged</b> {{ $waiting->pluck('description')->join(', ') }}. The voucher appears here once it is confirmed.</div>
                    @endif
                </section>
            @endif

            @if ($showMoney)
                <section class="tp-part" id="payments" aria-labelledby="payments-title">
                    <h2 id="payments-title">Payments</h2>
                    <dl class="tp-sums">
                        @if ($total > 0) <div><dt>Total price{{ $booking->taxAmount() > 0 ? ', tax included' : '' }}</dt><dd>{{ number_format($total, 2) }}</dd></div> @endif
                        <div><dt>You have paid</dt><dd>{{ number_format($paid, 2) }}</dd></div>
                        @if ($total > 0)
                            <div class="{{ $left > 0 ? 'is-due' : 'is-ok' }}"><dt>Left to pay</dt><dd>{{ $left > 0 ? number_format($left, 2) : 'Nothing, paid in full' }}</dd></div>
                        @endif
                    </dl>
                    @if ($total > 0 && $booking->items->where('status', '!=', BookingItemStatus::Cancelled)->whereNull('sell_price')->isNotEmpty())
                        <p class="tp-small">Some services have no price yet, so the total may still change.</p>
                    @endif
                    @if ($upi)
                        <div class="tp-pay">
                            <div class="tp-qr" role="img" aria-label="QR code to pay {{ number_format($payNow, 2) }} by UPI">{!! \App\Support\Upi::qr($upi, 180) !!}</div>
                            <div>
                                <h3 class="tp-sub">Pay {{ number_format($payNow, 2) }} by UPI</h3>
                                <p class="tp-text">Scan with GPay, PhonePe, Paytm or your bank app. On this phone, tap the button.</p>
                                <a href="{{ $upi }}" class="qp-btn is-main">Pay with a UPI app</a>
                                <p class="tp-small">UPI ID: <b>{{ $company->upi_id }}</b>. Payments show here once {{ $company->name }} notes them.</p>
                            </div>
                        </div>
                    @endif
                    @if ($total > 0 && $left < 0) <p class="tp-text">You paid {{ number_format(abs($left), 2) }} more than the price. Please contact {{ $company->name }} about it.</p> @endif

                    @if ($left > 0 && $plan->isNotEmpty())
                        <h3 class="tp-sub">When to pay</h3>
                        <ul class="qp-items">
                            @foreach ($plan as $row)
                                <li>
                                    <span>{{ $row['instalment']->label ?: 'Payment '.$loop->iteration }}
                                        <small class="{{ $row['state'] === 'late' ? 'is-late' : '' }}">{{ match ($row['state']) { 'paid' => 'Paid', 'late' => 'Was due '.$row['instalment']->due_on->format('j M Y'), default => 'Due '.$row['instalment']->due_on->format('j M Y') } }}</small></span>
                                    <b>{{ number_format($row['state'] === 'paid' ? (float) $row['instalment']->amount : $row['open'], 2) }}</b>
                                </li>
                            @endforeach
                        </ul>
                    @endif

                    @if ($payments->isNotEmpty())
                        <h3 class="tp-sub">Payments received</h3>
                        <ul class="qp-items">
                            @foreach ($payments as $payment)
                                <li>
                                    <span>{{ $payment->paid_at->format('j M Y') }}@if ($payment->method)<small>{{ $payment->method->label() }}</small>@endif</span>
                                    <b>{{ number_format((float) $payment->amount, 2) }}</b>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </section>
            @endif
        @endif

        <footer class="qp-foot">
            @if ($help) <a href="{{ $help }}" class="qp-btn is-main">Ask on WhatsApp</a> @endif
            @if (! $cancelled && $parts->isNotEmpty()) <button type="button" class="qp-btn" data-print>Print or save as PDF</button> @endif
            <x-public-contact :company="$company" />
        </footer>
    </main>
</body>
</html>
