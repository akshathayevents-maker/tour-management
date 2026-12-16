@extends('layouts.app')

@section('title', 'Suppliers')

@section('content')
@php
    $keys = ['q', 'type', 'location', 'available_from', 'available_to'];
    $link = fn (array $query) => route('suppliers.index', array_filter([...request()->only($keys), ...$query]));
    $filtered = request()->anyFilled($keys);
    $hues = ['hotel' => 'purple', 'transport' => 'blue', 'activity' => 'green', 'guide' => 'indigo', 'other' => 'slate'];
    // "today", "on 25 Dec 2026", or "from 25 Dec to 27 Dec 2026".
    $when = match (true) {
        ! $checking => 'today',
        $from->isSameDay($to) => 'on '.$from->format('j M Y'),
        default => 'from '.$from->format('j M').' to '.$to->format('j M Y'),
    };
    $column = ! $checking ? 'Today' : ($from->isSameDay($to) ? $from->format('j M') : $from->format('j M').' to '.$to->format('j M'));
    $shares = [
        ['Nothing noted', $openCount, 'slate', 'Call and ask'],
        ['On your trips', $bookedCount, 'blue', 'May still have room'],
        ['Not available', $notAvailableCount, 'red', 'They said no'],
    ];
@endphp

<div class="dash bk">
    <x-ix.head title="Suppliers">
        @if ($totalSuppliers === 0)
            The hotels, drivers, guides and partners who deliver your trips.
        @else
            <strong>{{ number_format($activeSuppliers) }}</strong> active out of {{ number_format($totalSuppliers) }}.
            @if ($upcomingCommitments > 0)
                <strong>{{ number_format($upcomingCommitments) }}</strong> {{ $upcomingCommitments === 1 ? 'has' : 'have' }} work coming up with you.
            @else
                None has work coming up with you.
            @endif
        @endif
        <x-slot:actions>
            <a href="{{ route('supplier-calendar') }}" class="bk-hero-btn">Open calendar</a>
            @can('create', \App\Models\Supplier::class)
                <a href="{{ route('suppliers.create') }}" class="bk-hero-btn is-main">Add supplier</a>
            @endcan
        </x-slot:actions>
    </x-ix.head>

    @if ($totalSuppliers > 0)
        <nav class="ix-stages" aria-label="Filter by type">
            <x-ix.stage label="All types" :count="$totalSuppliers" hue="navy" :href="$link(['type' => null])" :active="! request()->filled('type')" />
            @foreach ($types as $type)
                <x-ix.stage :label="$type->label()" :count="$typeCounts[$type->value] ?? 0" :hue="$hues[$type->value] ?? 'slate'"
                            :href="$link(['type' => $type->value])" :active="request('type') === $type->value" />
            @endforeach
        </nav>

        @if ($activeSuppliers > 0)
            <section class="dash-panel is-activity" aria-labelledby="supplier-free">
                <x-dash.panel-head id="supplier-free" icon="calendar" title="Your suppliers {{ $when }}" sub="All {{ number_format($activeSuppliers) }} active {{ Str::plural('supplier', $activeSuppliers) }}" />
                <div class="sup-bar" aria-hidden="true">
                    @foreach ($shares as [$label, $count, $hue])
                        @if ($count > 0) <span class="hue-{{ $hue }}" style="flex: {{ $count }} 1 0"></span> @endif
                    @endforeach
                </div>
                <div class="sup-keys is-three">
                    @foreach ($shares as [$label, $count, $hue, $note])
                        <p class="sup-key hue-{{ $hue }}"><b>{{ number_format($count) }}</b><span>{{ $label }}</span><small>{{ $note }}</small></p>
                    @endforeach
                </div>
            </section>
        @endif
    @endif

    <section class="dash-panel is-opportunities" aria-labelledby="supplier-list" style="--cols: minmax(0, 1.5fr) 6.5rem minmax(0, .8fr) minmax(0, 1.5fr) minmax(0, 1fr) 9.5rem">
        <x-dash.panel-head id="supplier-list" icon="suppliers" title="{{ $filtered ? 'Matching suppliers' : 'All suppliers' }}"
            :sub="$suppliers->total() > 0 ? 'Showing '.$suppliers->firstItem().' to '.$suppliers->lastItem().' of '.number_format($suppliers->total()).($checking ? ', not available ones last' : ', A to Z') : null" />

        @if ($totalSuppliers > 0)
            <x-ix.tools :action="route('suppliers.index')" placeholder="Supplier name or phone" :keep="['type']" :filters="['location', 'available_from', 'available_to']">
                <label class="bk-label">Location
                    <select name="location" class="bk-input" data-auto-submit>
                        <option value="">All locations</option>
                        @foreach ($locations as $location)
                            <option value="{{ $location }}" @selected(request('location') === $location)>{{ $location }}</option>
                        @endforeach
                        <option value="__unspecified__" @selected(request('location') === '__unspecified__')>Not specified</option>
                    </select>
                </label>
                <label class="bk-label">Travel from
                    <input type="date" name="available_from" value="{{ request('available_from') }}" class="bk-input">
                </label>
                <label class="bk-label">Travel until
                    <input type="date" name="available_to" value="{{ request('available_to') }}" class="bk-input">
                </label>
            </x-ix.tools>
        @endif

        @if ($suppliers->isEmpty())
            <x-ix.empty :filtered="$filtered" :clear="route('suppliers.index')" title="No suppliers yet">
                <p>Add the partners you work with so you can assign them to bookings and note the dates they are not available.</p>
                @can('create', \App\Models\Supplier::class)
                    <a href="{{ route('suppliers.create') }}" class="bk-btn is-main">Add your first supplier</a>
                @endcan
            </x-ix.empty>
        @else
            <div class="ix-cols" aria-hidden="true"><span>Supplier</span><span>Type</span><span>Location</span><span>{{ $column }}</span><span>Next job with you</span><span></span></div>
            @foreach ($suppliers as $supplier)
                @php
                    ['status' => $state, 'bookings' => $jobs, 'notice' => $notice] = $onDates[$supplier->id];
                    $next = $supplier->bookingItems
                        ->filter(fn ($i) => $i->start_at?->isFuture() && in_array($i->status, \App\Enums\BookingItemStatus::activeForConflicts(), true))
                        ->sortBy('start_at')->first();
                    $type = $supplier->type?->value;
                @endphp
                <article class="ix-row {{ $supplier->is_active ? '' : 'is-off' }}">
                    <div class="ix-cell is-first">
                        <a href="{{ route('suppliers.show', $supplier) }}" class="desk-title ix-link">{{ $supplier->name }}</a>
                        <span class="desk-context">{{ collect([$supplier->phone, $supplier->email])->filter()->join(' · ') ?: 'No contact details' }}</span>
                    </div>
                    <div class="ix-cell" data-label="Type"><span class="ix-tag hue-{{ $hues[$type] ?? 'slate' }}">{{ $supplier->type?->label() ?? 'No type' }}</span>@if ($supplier->hotel_category) <small class="desk-context">{{ $supplier->hotel_category }}</small>@endif</div>
                    <div class="ix-cell" data-label="Location"><span class="{{ $supplier->operating_location ? 'desk-relative' : 'desk-context' }}">{{ $supplier->operating_location ?? 'Not specified' }}</span></div>
                    <div class="ix-cell" data-label="{{ $column }}">
                        @if ($notice)
                            <span class="ix-tag hue-red">Not available</span>
                            <span class="desk-context" title="{{ $notice->summary() }}. {{ $notice->notedLabel() }}">{{ $notice->reason ?: $notice->notedLabel() }}</span>
                        @elseif ($state === 'booked')
                            <span class="ix-tag hue-blue">{{ $jobs }} {{ Str::plural('booking', $jobs) }}</span>
                        @else
                            <span class="desk-context">Nothing noted</span>
                        @endif
                    </div>
                    <div class="ix-cell" data-label="Next job with you">
                        @if ($next)
                            <span class="desk-relative">{{ $next->start_at->format('j M Y') }}</span>
                            <span class="desk-context">Booking #{{ $next->booking->number }}</span>
                        @else
                            <span class="desk-context">None planned</span>
                        @endif
                    </div>
                    <div class="is-corner ix-num">
                        @if (! $supplier->is_active)
                            <span class="ix-tag is-blank">Inactive</span>
                        @elseif (! $notice)
                            <a href="{{ route('suppliers.show', ['supplier' => $supplier, 'from' => $from->toDateString(), 'to' => $to->toDateString()]) }}#not-available"
                               class="bk-btn is-small na-row-btn" data-na-open data-url="{{ route('supplier-availabilities.store', $supplier) }}" data-name="{{ $supplier->name }}"
                               data-from="{{ $from->toDateString() }}" data-to="{{ $to->toDateString() }}" aria-label="Mark {{ $supplier->name }} not available">Mark unavailable</a>
                        @endif
                    </div>
                </article>
            @endforeach
            @if ($suppliers->hasPages()) <div class="ix-pages">{{ $suppliers->links() }}</div> @endif
        @endif
    </section>
</div>
<x-not-available-dialog />
@endsection
