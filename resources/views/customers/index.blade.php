@extends('layouts.app')

@section('title', 'Customers')

@section('content')
@inject('ownership', 'App\Services\OwnershipService')
@php
    $staff = $ownership->staff();
    $link = fn (?string $filter) => route('customers.index', array_filter([...request()->only(['q', 'owner']), 'filter' => $filter]));
    $current = request('filter');
    $filtered = request()->anyFilled(['q', 'filter', 'owner']);
@endphp

<div class="dash bk">
    <x-ix.head title="Customers">
        @if ($stats['total'] === 0)
            Everyone you plan travel for, with their trips and payments.
        @elseif ($stats['withBalance'] > 0)
            <strong>{{ number_format($stats['outstandingTotal'], 0) }}</strong> still to collect from
            {{ number_format($stats['withBalance']) }} {{ Str::plural('customer', $stats['withBalance']) }}.
            @if ($stats['nextTravelDate']) Next departure {{ \Illuminate\Support\Carbon::parse($stats['nextTravelDate'])->format('j M Y') }}. @endif
        @else
            Nobody owes you anything.
            @if ($stats['nextTravelDate']) Next departure {{ \Illuminate\Support\Carbon::parse($stats['nextTravelDate'])->format('j M Y') }}. @endif
        @endif
        <x-slot:actions>
            @can('create', \App\Models\Customer::class)
                <a href="{{ route('customers.create') }}" class="bk-hero-btn is-main">Add customer</a>
            @endcan
        </x-slot:actions>
    </x-ix.head>

    @if ($stats['total'] > 0)
        <nav class="ix-stages" aria-label="Filter customers">
            <x-ix.stage label="Total customers" :count="$stats['total']" hue="navy" :href="$link(null)" :active="! request()->filled('filter')" />
            <x-ix.stage label="Owe a balance" :count="$stats['withBalance']" hue="red" :href="$link('with_balance')" :active="$current === 'with_balance'" />
            <x-ix.stage label="Upcoming trips" :count="$stats['upcomingTrips']" hue="blue" :href="$link('upcoming_trips')" :active="$current === 'upcoming_trips'" />
            <x-ix.stage label="Have booked" :count="$stats['withBookings']" hue="green" :href="$link('with_bookings')" :active="$current === 'with_bookings'" />
            <x-ix.stage label="New this month" :count="$stats['addedThisMonth']" hue="purple" :href="$link('recent')" :active="$current === 'recent'" />
        </nav>
    @endif

    <section class="dash-panel is-activity" aria-labelledby="customer-list" style="--cols: minmax(0, 1.5fr) minmax(0, 1.3fr) minmax(0, 1.2fr) 7rem 4rem">
        <x-dash.panel-head id="customer-list" icon="people" title="{{ $filtered ? 'Matching customers' : 'All customers' }}"
            :sub="$customers->total() > 0 ? 'Showing '.$customers->firstItem().' to '.$customers->lastItem().' of '.number_format($customers->total()).', newest first' : null" />

        @if ($stats['total'] > 0)
            <x-ix.tools :action="route('customers.index')" placeholder="Name, phone or email" :keep="['filter']" :filters="['owner']">
                <x-ix.owner-filter :staff="$staff" />
            </x-ix.tools>
        @endif

        @if ($customers->isEmpty())
            <x-ix.empty :filtered="$filtered" :clear="route('customers.index')" title="No customers yet">
                <p>Add a customer here, or turn a lead into one when they are ready to travel.</p>
                @can('create', \App\Models\Customer::class)
                    <a href="{{ route('customers.create') }}" class="bk-btn is-main">Add your first customer</a>
                @endcan
            </x-ix.empty>
        @else
            <div class="ix-cols" aria-hidden="true"><span>Customer</span><span>Travel</span><span>Paid so far</span><span class="ix-num">Still owes</span><span></span></div>
            @foreach ($customers as $customer)
                @php
                    $trip = $customer->upcomingTrip;
                    $lastTrip = $customer->trips->first(fn ($t) => $t->status !== \App\Enums\TripStatus::Cancelled);
                    $lastEnquiry = $customer->enquiries->first();
                    $value = $customer->totalBookingValue;
                    $share = $value > 0 ? min(100, max(0, $customer->totalCollected / $value * 100)) : 0;
                @endphp
                <article class="ix-row">
                    <div class="ix-who is-first">
                        <x-avatar :name="$customer->name" />
                        <div>
                            <a href="{{ route('customers.show', $customer) }}" class="desk-title ix-link">{{ $customer->name }}</a>
                            <span class="desk-context">{{ collect([$customer->phone, $customer->email])->filter()->join(' · ') ?: 'No contact details' }}</span>
                            @if ($place = collect([$customer->city, $customer->country])->filter()->join(', '))
                                <span class="desk-context">{{ $place }}</span>
                            @endif
                        </div>
                    </div>
                    <div class="ix-cell is-full" data-label="Travel">
                        @if ($trip)
                            <span class="ix-place">{{ $trip->destination }}</span>
                            <span class="desk-context"><span class="is-ok">{{ $trip->start_date->isToday() ? 'Leaves today' : 'Leaves '.$trip->start_date->format('j M Y') }}</span></span>
                        @elseif ($lastTrip)
                            <span class="ix-place">{{ $lastTrip->destination }}</span>
                            <span class="desk-context">{{ $lastTrip->start_date ? 'Last trip, '.$lastTrip->start_date->format('j M Y') : 'Trip dates not set' }}</span>
                        @elseif ($lastEnquiry)
                            <span class="ix-place">{{ $lastEnquiry->destination }}</span>
                            <span class="desk-context">Asked {{ $lastEnquiry->created_at->diffForHumans() }}</span>
                        @else
                            <span class="desk-context">No activity yet</span>
                        @endif
                    </div>
                    <div class="ix-cell" data-label="Paid so far">
                        @if ($customer->bookings_count === 0)
                            <span class="desk-context">No Bookings Yet</span>
                        @elseif ($customer->billableCount === 0)
                            <span class="desk-context">Cancelled</span>
                        @elseif ($value <= 0)
                            <span class="desk-relative">No price yet</span>
                            <span class="desk-context">{{ $customer->billableCount }} {{ Str::plural('booking', $customer->billableCount) }}</span>
                        @else
                            <span class="ix-pay">
                                <b>{{ number_format($customer->totalCollected, 0) }}</b> of {{ number_format($value, 0) }}
                                <span class="dep-bar"><span style="width: {{ $share }}%"></span></span>
                            </span>
                            <span class="desk-context">{{ $customer->billableCount }} {{ Str::plural('booking', $customer->billableCount) }}</span>
                        @endif
                    </div>
                    <div class="ix-cell ix-num" data-label="Still owes">
                        @if ($customer->outstandingBalance > 0)
                            <span class="ix-owe">{{ number_format($customer->outstandingBalance, 0) }}</span>
                        @elseif ($value > 0)
                            <span class="ix-tag hue-green">Paid in full</span>
                        @else
                            <span class="desk-context">Nothing</span>
                        @endif
                    </div>
                    <div class="is-corner ix-num">
                        <x-ix.owned :record="$customer" :staff="$staff" />
                        @can('update', $customer)
                            <a href="{{ route('customers.edit', $customer) }}" class="bk-btn is-small ix-above" aria-label="Edit {{ $customer->name }}">Edit</a>
                        @endcan
                    </div>
                </article>
            @endforeach
            @if ($customers->hasPages()) <div class="ix-pages">{{ $customers->links() }}</div> @endif
        @endif
    </section>
</div>
@endsection
