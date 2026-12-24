@extends('layouts.app')

@section('title', $supplier->name)

@section('content')
@php
    $count = fn (string $stage) => $stages->get($stage)?->count() ?? 0;
    $next = $stages->get('now')?->first() ?? $stages->get('upcoming')?->first();
    $nextDate = $next ? ($next->start_at ?? $next->booking->trip?->start_date) : null;
    $coming = $count('now') + $count('upcoming');
    $whatsApp = \App\Support\WhatsApp::link($supplier->whatsapp ?: $supplier->phone, "Hello {$supplier->name},");
    $share = $totalCost > 0 ? min(100, max(0, $totalPaid / $totalCost * 100)) : 0;
    $titles = ['now' => 'Running now', 'upcoming' => 'Coming up', 'undated' => 'No date yet', 'taken' => 'Finished', 'dropped' => 'Cancelled'];
    $left = $serviceLimit;
@endphp

<div class="dash bk">
    <header class="bk-hero">
        <div class="bk-hero-main">
            <x-avatar :name="$supplier->name" size="lg" />
            <div class="bk-hero-title">
                <div class="bk-badges">
                    <span class="dep-countdown">{{ $supplier->type?->label() ?? 'Supplier' }}{{ $supplier->hotel_category ? ' · '.$supplier->hotel_category : '' }}</span>
                    @unless ($supplier->is_active) <x-status-badge color="slate" label="Inactive" /> @endunless
                    @if ($today['notice']) <span class="dep-countdown is-near">Not available today</span> @endif
                </div>
                <h2>{{ $supplier->name }}</h2>
                <p>
                    @if ($supplier->phone) <a href="tel:{{ preg_replace('/[^\d+]/', '', $supplier->phone) }}">{{ $supplier->phone }}</a> @endif
                    @if ($supplier->phone && $supplier->email) &middot; @endif
                    @if ($supplier->email) <a href="mailto:{{ $supplier->email }}">{{ $supplier->email }}</a> @endif
                    @if (! $supplier->phone && ! $supplier->email) No contact details yet @endif
                </p>
                <p class="bk-hero-meta">
                    {{ collect([
                        $supplier->operating_location ? Str::ucfirst($supplier->operating_location) : 'Location not set',
                        $supplier->whatsapp && $supplier->whatsapp !== $supplier->phone ? 'WhatsApp '.$supplier->whatsapp : null,
                        'Added '.$supplier->created_at->format('j M Y'),
                    ])->filter()->join(' · ') }}
                </p>
            </div>
        </div>
        <div class="bk-actions">
            @if ($whatsApp) <a href="{{ $whatsApp }}" target="_blank" rel="noopener" class="bk-hero-btn is-main">WhatsApp</a> @endif
            <a href="{{ route('suppliers.statement', $supplier) }}" class="bk-hero-btn">Statement</a>
            <a href="{{ route('suppliers.edit', $supplier) }}" class="bk-hero-btn">Edit</a>
            @if ($supplierContact = $supplier->contact)
                <a href="{{ route('contacts.show', $supplierContact) }}" class="bk-hero-btn">Open in Contacts</a>
            @else
                <form method="POST" action="{{ route('contacts.from-supplier', $supplier) }}">
                    @csrf
                    <button class="bk-hero-btn" title="Track referrals and conversations with them">Add to Contacts</button>
                </form>
            @endif
        </div>
        @if ($supplier->notes) <p class="cust-note"><b>Note</b> {{ $supplier->notes }}</p> @endif
    </header>

    <dl class="cust-stats">
        <div class="hue-blue">
            <dt>Coming up</dt>
            <dd>{{ $coming }}</dd>
            <dd class="cust-sub">{{ $count('now') ? $count('now').' running now' : ($nextDate ? 'Next on '.$nextDate->format('j M Y') : 'Nothing booked ahead') }}</dd>
        </div>
        <div class="hue-navy">
            <dt>Used in</dt>
            <dd>{{ $bookingCount }} {{ Str::plural('booking', $bookingCount) }}</dd>
            <dd class="cust-sub">{{ $count('taken') }} {{ Str::plural('service', $count('taken')) }} finished</dd>
        </div>
        <div class="hue-green">
            <dt>Paid to them</dt>
            <dd>{{ number_format($totalPaid, 0) }}</dd>
            <dd class="cust-sub">Of {{ number_format($totalCost, 0) }} total cost</dd>
        </div>
        <div class="{{ $totalPayable > 0 ? 'hue-red' : 'hue-slate' }}">
            <dt>Still to pay</dt>
            <dd>{{ number_format($totalPayable, 0) }}</dd>
            <dd class="cust-sub">{{ $withoutCost ? 'Cost not set on '.$withoutCost.' '.Str::plural('service', $withoutCost) : ($totalPayable > 0 ? 'Across all bookings' : 'Nothing to pay') }}</dd>
        </div>
    </dl>

    @include('suppliers._not_available')

    <div class="bk-grid">
        <div class="bk-col">
            <section class="dash-panel is-bookings" id="services" aria-labelledby="services-title">
                <x-dash.panel-head id="services-title" icon="services" title="Services"
                    :sub="$serviceTotal === 0 ? null : ($serviceTotal > $serviceLimit ? 'Showing '.$serviceLimit.' of '.number_format($serviceTotal) : $serviceTotal.' '.Str::plural('service', $serviceTotal))">
                    @if ($serviceTotal > $serviceLimit)
                        <a href="{{ route('suppliers.show', ['supplier' => $supplier, 'services' => 'all']) }}#services" class="dash-link">Show all</a>
                    @endif
                </x-dash.panel-head>
                @if ($serviceTotal === 0)
                    <p class="dash-none">Not used in any booking yet.</p>
                @else
                    <div @if ($serviceTotal > 10) class="svc-scroll" tabindex="0" role="region" aria-labelledby="services-title" @endif>
                        @foreach ($stages as $stage => $group)
                            @continue ($left <= 0)
                            <h4 class="cust-stage is-{{ $stage }}">{{ $titles[$stage] }} <span>{{ $group->count() }}</span></h4>
                            @foreach ($group->take($left) as $item)
                                @include('suppliers._service')
                            @endforeach
                            @php $left -= $group->count(); @endphp
                        @endforeach
                    </div>
                @endif
            </section>
        </div>

        <div class="bk-col">
            <section class="dash-panel is-money" aria-labelledby="payments-title">
                <x-dash.panel-head id="payments-title" icon="suppliers" title="Payments to them"
                    :sub="$paymentTotal === 0 ? null : ($paymentTotal > $recentPayments->count() ? 'Latest '.$recentPayments->count().' of '.number_format($paymentTotal) : $paymentTotal.' '.Str::plural('payment', $paymentTotal))" />
                @if ($supplier->payment_terms)
                    <p class="it-intro"><b>Payment terms:</b> {{ $supplier->payment_terms }}</p>
                @endif
                @if ($totalCost > 0)
                    <div class="cust-paid">
                        <span class="ix-pay"><b>{{ number_format($totalPaid, 0) }}</b> of {{ number_format($totalCost, 0) }} paid <span class="dep-bar"><span style="width: {{ $share }}%"></span></span></span>
                    </div>
                @endif
                @if ($paidOnCancelled > 0)
                    <p class="cust-refund">{{ number_format($paidOnCancelled, 0) }} was paid for cancelled services. Check if they have to return it.</p>
                @endif
                @if ($recentPayments->isEmpty())
                    <p class="dash-none">No payments yet. Payments are added on the booking.</p>
                @else
                    <div class="cust-scroll">
                        @foreach ($recentPayments as $payment)
                            <a href="{{ route('bookings.show', $payment->bookingItem->booking) }}" class="cust-row {{ $payment->isVoided() ? 'is-void' : '' }}">
                                <span class="bk-pay-main">
                                    <span class="desk-title">{{ $payment->paid_at->format('j M Y') }}</span>
                                    <span class="desk-context">{{ collect([$payment->bookingItem->description, $payment->method?->label(), $payment->reference])->filter()->join(' · ') }}</span>
                                    @if ($payment->isVoided()) <span class="desk-context">Voided{{ $payment->voided_reason ? ': '.$payment->voided_reason : '' }}</span> @endif
                                </span>
                                <b class="bk-amount">{{ number_format($payment->amount, 2) }}</b>
                            </a>
                        @endforeach
                    </div>
                @endif
            </section>
            @if ($activityTotal) <x-dash.activity-log :activities="$activities" :total="$activityTotal" /> @endif
        </div>
    </div>
</div>
@endsection
