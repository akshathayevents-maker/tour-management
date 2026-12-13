@extends('layouts.app')

@section('title', 'Bookings')

@section('content')
@inject('ownership', 'App\Services\OwnershipService')
@php
    $staff = $ownership->staff();
    $keys = ['q', 'status', 'balance', 'services', 'owner'];
    $link = fn (array $query) => route('bookings.index', array_filter([...request()->only($keys), ...$query]));
    $filtered = request()->anyFilled($keys);
@endphp

<div class="dash bk">
    <x-ix.head title="Bookings">
        @if ($totalBookings === 0)
            Confirmed trips, with every service and payment in one place.
        @else
            @if ($outstandingBalanceCount > 0)
                <strong>{{ number_format($outstandingBalanceTotal, 0) }}</strong> still to collect from {{ number_format($outstandingBalanceCount) }} {{ Str::plural('booking', $outstandingBalanceCount) }}.
            @else
                Nothing left to collect.
            @endif
            @if ($pendingSupplierItemsCount > 0)
                <strong>{{ number_format($pendingSupplierItemsCount) }}</strong> {{ Str::plural('service', $pendingSupplierItemsCount) }} waiting on suppliers.
            @endif
        @endif
        <x-slot:actions>
            @can('create', \App\Models\Booking::class)
                <a href="{{ route('bookings.create') }}" class="bk-hero-btn is-main">New booking</a>
            @endcan
        </x-slot:actions>
    </x-ix.head>

    @if ($totalBookings > 0)
        <nav class="ix-stages" aria-label="Filter by status">
            <x-ix.stage label="All" :count="$totalBookings" hue="navy" :href="$link(['status' => null])" :active="! request()->filled('status')" />
            @foreach ($statuses as $status)
                <x-ix.stage :label="$status->label()" :count="$statusCounts[$status->value] ?? 0" :hue="$status->badgeColor()"
                            :href="$link(['status' => $status->value])" :active="request('status') === $status->value" />
            @endforeach
        </nav>
    @endif

    <section class="dash-panel is-action {{ $attentionTotal === 0 ? 'is-clear' : '' }}" aria-labelledby="booking-attention">
        <x-dash.panel-head id="booking-attention" :icon="$attentionTotal === 0 ? 'clear' : 'payments'"
            :title="$attentionTotal === 0 ? 'No outstanding balances' : 'Needs your attention ('.$attentionTotal.')'"
            :sub="$attentionTotal === 0 ? 'No booking owes you money.' : 'Bookings that still owe you, largest first'">
            @if ($attentionTotal > $attentionShown)
                <a href="{{ route('bookings.index', ['balance' => 'outstanding']) }}" class="dash-link">See all {{ number_format($attentionTotal) }}</a>
            @endif
        </x-dash.panel-head>
        @if ($attentionItems->isNotEmpty())
            <ul class="desk-list">
                @foreach ($attentionItems as $booking)
                    @php $start = $booking->trip->start_date; @endphp
                    <li>
                        <a href="{{ route('bookings.show', $booking) }}" class="desk-row {{ $start && $start->lte(today()) ? 'is-late' : 'is-soon' }}">
                            <span class="desk-tag is-collect">Collect</span>
                            <span class="desk-main">
                                <span class="desk-title">{{ $booking->customer->name }}, {{ $booking->trip->destination }}</span>
                                <span class="desk-context">Booking #{{ $booking->id }}, {{ number_format($booking->totalPaid(), 0) }} of {{ number_format($booking->totalSellPrice(), 0) }} paid</span>
                            </span>
                            <span class="desk-when desk-relative">
                                @if (! $start) Dates not set
                                @elseif ($start->isToday()) Leaves today
                                @else {{ $start->lt(today()) ? 'Left' : 'Leaves' }} {{ $start->format('j M Y') }}
                                @endif
                            </span>
                            <span class="desk-amount">{{ number_format($booking->amountRemaining(), 0) }}</span>
                            <span class="desk-go" aria-hidden="true">&rsaquo;</span>
                        </a>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>

    <section class="dash-panel is-bookings" aria-labelledby="booking-list" style="--cols: minmax(0, 1.6fr) minmax(0, 1fr) minmax(0, 1fr) minmax(0, 1.2fr) 6rem 6.5rem">
        <x-dash.panel-head id="booking-list" icon="bookings" title="{{ $filtered ? 'Matching bookings' : 'All bookings' }}"
            :sub="$bookings->total() > 0 ? 'Showing '.$bookings->firstItem().' to '.$bookings->lastItem().' of '.number_format($bookings->total()).', newest first' : null" />

        @if ($totalBookings > 0)
            <x-ix.tools :action="route('bookings.index')" placeholder="Customer, phone, destination or booking number" :keep="['status']" :filters="['balance', 'services', 'owner']">
                <label class="bk-label">Payment
                    <select name="balance" class="bk-input" onchange="this.form.submit()">
                        <option value="">Any</option>
                        <option value="outstanding" @selected(request('balance') === 'outstanding')>Still owes ({{ $outstandingBalanceCount }})</option>
                    </select>
                </label>
                <label class="bk-label">Services
                    <select name="services" class="bk-input" onchange="this.form.submit()">
                        <option value="">Any</option>
                        <option value="waiting" @selected(request('services') === 'waiting')>To confirm ({{ $awaitingSuppliersCount }})</option>
                    </select>
                </label>
                <x-ix.owner-filter :staff="$staff" />
            </x-ix.tools>
        @endif

        @if ($bookings->isEmpty())
            <x-ix.empty :filtered="$filtered" :clear="route('bookings.index')" title="No bookings yet">
                <p>When a customer says yes to a trip, book it here to track services, suppliers and payments.</p>
                @can('create', \App\Models\Booking::class)
                    <a href="{{ route('bookings.create') }}" class="bk-btn is-main">Create your first booking</a>
                @endcan
            </x-ix.empty>
        @else
            <div class="ix-cols" aria-hidden="true"><span>Booking</span><span>Travel dates</span><span>Services</span><span>Paid so far</span><span class="ix-num">Still owes</span><span class="ix-num">Status</span></div>
            @foreach ($bookings as $booking)
                @php
                    $start = $booking->trip->start_date;
                    $end = $booking->trip->end_date;
                    $live = $booking->status === \App\Enums\BookingStatus::Confirmed;
                    $days = $start ? (int) today()->diffInDays($start->copy()->startOfDay(), false) : null;
                    $services = $booking->items->reject(fn ($i) => $i->status === \App\Enums\BookingItemStatus::Cancelled);
                    $confirmed = $services->filter(fn ($i) => $i->status === \App\Enums\BookingItemStatus::Confirmed)->count();
                    $value = $booking->totalSellPrice();
                    $paid = $booking->totalPaid();
                    $owes = $booking->amountRemaining();
                @endphp
                <article class="ix-row">
                    <div class="ix-cell is-first">
                        <a href="{{ route('bookings.show', $booking) }}" class="ix-place ix-link">{{ $booking->trip->destination }}</a>
                        <span class="desk-context"><span class="work-ref">#{{ $booking->id }}</span> {{ $booking->customer->name }}</span>
                    </div>
                    <div class="ix-cell" data-label="Travel dates">
                        @if ($start)
                            <span class="desk-relative">{{ $start->format('j M') }}{{ $end ? ' to '.$end->format('j M') : '' }}</span>
                            <span class="desk-context">
                                @if (! $live) {{ $start->format('Y') }}
                                @elseif ($days > 0) {{ $days === 1 ? 'Leaves tomorrow' : "In {$days} days" }}
                                @elseif ($days === 0) Leaves today
                                @elseif ($end && $end->gte(today())) Travelling now
                                @else Dates have passed
                                @endif
                            </span>
                        @else
                            <span class="desk-context">Dates not set</span>
                        @endif
                    </div>
                    <div class="ix-cell" data-label="Services">
                        @if ($services->isEmpty())
                            <span class="ix-tag is-blank">None added</span>
                        @elseif ($confirmed === $services->count())
                            <span class="ix-tag hue-green">All {{ $confirmed }} confirmed</span>
                        @else
                            <span class="ix-tag {{ $live ? 'hue-amber' : 'hue-slate' }}">{{ $confirmed }} of {{ $services->count() }} confirmed</span>
                        @endif
                    </div>
                    <div class="ix-cell" data-label="Paid so far">
                        @if ($value > 0)
                            <span class="ix-pay">
                                <b>{{ number_format($paid, 0) }}</b> of {{ number_format($value, 0) }}
                                <span class="dep-bar"><span style="width: {{ min(100, max(0, $paid / $value * 100)) }}%"></span></span>
                            </span>
                        @else
                            <span class="desk-context">No price yet</span>
                        @endif
                    </div>
                    <div class="ix-cell ix-num" data-label="Still owes">
                        @if (! $booking->isBillable())
                            <span class="desk-context">Nothing due</span>
                        @elseif ($owes > 0)
                            <span class="ix-owe">{{ number_format($owes, 0) }}</span>
                        @elseif ($value > 0)
                            <span class="ix-tag hue-green">Paid</span>
                        @else
                            <span class="desk-context">Nothing</span>
                        @endif
                    </div>
                    <div class="is-corner ix-num">
                        <span class="ix-tag hue-{{ $booking->status->badgeColor() }}">{{ $booking->status->label() }}</span>
                        <x-ix.owned :record="$booking" :staff="$staff" />
                    </div>
                </article>
            @endforeach
            @if ($bookings->hasPages()) <div class="ix-pages">{{ $bookings->links() }}</div> @endif
        @endif
    </section>
</div>
@endsection
