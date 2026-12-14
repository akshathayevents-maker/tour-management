@extends('layouts.app')

@section('title', $day->format('j M Y'))

@section('content')
@php
    use App\Enums\BookingItemStatus as Status;
    use App\Enums\QuotationLineCategory as Category;

    $away = (int) today()->diffInDays($day, false);
    $when = match (true) {
        $away === 0 => 'Today',
        $away === 1 => 'Tomorrow',
        $away === -1 => 'Yesterday',
        $away > 1 => "In {$away} days",
        default => abs($away).' days ago',
    };
    $link = fn ($date) => route('supplier-calendar.day', ['date' => $date->toDateString(), ...$keep]);
    $count = fn (int $n, string $word) => number_format($n).' '.Str::plural($word, $n);
    $said = fn ($note) => $note->reason ?: 'Not available';
    $until = fn ($note) => $note->ends_on->isSameDay($day) ? 'This day only' : 'Until '.$note->ends_on->format('j M Y');

    // Where this date falls inside the service.
    $stage = function ($item) use ($day) {
        $start = $item->start_at->copy()->startOfDay();
        $end = ($item->end_at ?? $item->start_at)->copy()->startOfDay();
        $length = (int) $start->diffInDays($end);
        $nth = (int) $start->diffInDays($day) + 1;
        $time = $nth === 1 && $item->start_at->format('H:i') !== '00:00' ? $item->start_at->format('g:i a') : null;
        $place = match (true) {
            $length === 0 => $time ? null : 'One day',
            $item->category === Category::Hotel => $nth > $length ? 'Checks out' : "Night {$nth} of {$length}",
            default => "Day {$nth} of ".($length + 1),
        };

        return collect([$place, $time])->filter()->join(', ');
    };
    $hasSide = $moves->isNotEmpty() || $otherRefusals->isNotEmpty() || $free->isNotEmpty();
    $quiet = $groups->isEmpty() && ! $hasSide;
@endphp

<div class="dash bk">
    <header class="bk-hero cd-hero">
        <div class="cd-date">
            <span class="cd-number" aria-hidden="true">{{ $day->day }}</span>
            <div class="cd-words">
                <a href="{{ route('supplier-calendar', ['date' => $day->toDateString(), ...$keep]) }}" class="cd-back">&larr; Back to calendar</a>
                <h2><span class="sr-only">{{ $day->day }} </span>{{ $day->format('l, F Y') }}</h2>
                <p>
                    <b>{{ $when }}.</b>
                    @if ($quiet)
                        Nothing planned.
                    @else
                        {{ collect([
                            $bookingCount ? $count($bookingCount, 'booking') : null,
                            $travellerCount ? $count($travellerCount, 'traveller') : null,
                            $refusals->isNotEmpty() ? $count($refusals->count(), 'supplier').' not available' : null,
                        ])->filter()->join(', ') ?: $count($free->count(), 'supplier').' said they are free' }}.
                    @endif
                </p>
            </div>
        </div>
        <nav class="bk-actions" aria-label="Other days">
            <a href="{{ $link($day->copy()->subDay()) }}" class="bk-hero-btn" rel="prev"><span aria-hidden="true">&lsaquo;&nbsp;</span>{{ $day->copy()->subDay()->format('D j M') }}</a>
            @unless ($away === 0) <a href="{{ $link(today()) }}" class="bk-hero-btn">Today</a> @endunless
            <a href="{{ $link($day->copy()->addDay()) }}" class="bk-hero-btn" rel="next">{{ $day->copy()->addDay()->format('D j M') }}<span aria-hidden="true">&nbsp;&rsaquo;</span></a>
        </nav>
    </header>

    @if ($attention->isNotEmpty())
        <section class="dash-panel is-action" aria-labelledby="day-attention">
            <x-dash.panel-head id="day-attention" icon="action" title="Needs your attention ({{ $attention->count() }})" sub="Sort these out first" />
            <ul class="desk-list">
                @foreach ($attention as $item)
                    <li class="cd-row relative">
                        <span class="cd-main">
                            <a href="{{ route('bookings.show', $item->booking) }}" class="desk-title ix-link">{{ $item->booking->customer->name }}, {{ $item->description }}</a>
                            <span class="desk-context">
                                @if ($item->supplier_id === null)
                                    No supplier chosen yet. Pick one and ask them.
                                @else
                                    {{ $item->supplier?->name ?? 'The supplier' }} said no ({{ Str::lower($said($refusals[$item->supplier_id])) }}) and this service is not confirmed. Check with them or pick another.
                                @endif
                            </span>
                        </span>
                        <span class="desk-go" aria-hidden="true">&rsaquo;</span>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    @if ($quiet)
        <section class="dash-panel"><p class="dash-none">No bookings, trips or supplier notes on this date.</p></section>
    @endif

    <div class="{{ $groups->isNotEmpty() && $hasSide ? 'cd-split' : '' }}">
        @if ($groups->isNotEmpty())
            <section class="dash-panel is-bookings" aria-labelledby="day-suppliers">
                <x-dash.panel-head id="day-suppliers" icon="services" title="Booked on this date" sub="{{ $count($serviceCount, 'service') }}, grouped by supplier" />
                <div class="cd-scroll">
                    @foreach ($groups as $group)
                        @php
                            $supplier = $group['supplier'];
                            $refusal = $group['refusal'];
                            $whatsApp = $supplier ? \App\Support\WhatsApp::link($supplier->whatsapp ?: $supplier->phone, "Hello {$supplier->name}, about {$day->format('j M Y')}: ") : null;
                        @endphp
                        <article class="cd-group {{ $refusal ? 'is-no' : '' }}">
                            <header class="cd-supplier">
                                <div class="cd-main">
                                    <h4>
                                        @if ($supplier)
                                            <a href="{{ route('suppliers.show', $supplier) }}" class="cd-name">{{ $group['name'] }}</a>
                                        @else
                                            <span class="cd-name">{{ $group['name'] }}</span>
                                        @endif
                                        @if ($refusal) <span class="cd-no">{{ $said($refusal) }}</span> @endif
                                    </h4>
                                    <p class="desk-context">
                                        {{ collect([$supplier?->type?->label(), $supplier?->operating_location, $count($group['bookings'], 'booking'), $group['travellers'] ? $count($group['travellers'], 'traveller') : null])->filter()->join(' · ') }}
                                    </p>
                                    @if ($refusal)
                                        <p class="cd-hint">No new bookings on this date. {{ $group['unconfirmed'] === 0 ? 'Yours are all confirmed.' : $count($group['unconfirmed'], 'booking').' of yours not confirmed yet.' }}</p>
                                    @endif
                                </div>
                                @if ($supplier && ($supplier->phone || $whatsApp))
                                    <div class="cd-contact">
                                        @if ($supplier->phone) <a href="tel:{{ preg_replace('/[^\d+]/', '', $supplier->phone) }}" class="bk-btn is-small" aria-label="Call {{ $supplier->name }}">Call</a> @endif
                                        @if ($whatsApp) <a href="{{ $whatsApp }}" target="_blank" rel="noopener" class="bk-btn is-small" aria-label="WhatsApp {{ $supplier->name }}">WhatsApp</a> @endif
                                    </div>
                                @endif
                            </header>
                            <ul>
                                @foreach ($group['items'] as $item)
                                    @php $confirmed = $item->status === Status::Confirmed; @endphp
                                    <li class="cd-row is-service relative">
                                        <span class="cd-main">
                                            <a href="{{ route('bookings.show', $item->booking) }}" class="desk-title ix-link">{{ $item->booking->customer->name }}</a>
                                            <span class="desk-context">{{ collect([$item->description, $item->booking->trip->destination, $item->booking->trip->travellers_count ? $count($item->booking->trip->travellers_count, 'traveller') : null])->filter()->join(' · ') }}</span>
                                        </span>
                                        <span class="cd-stage">{{ $stage($item) }}</span>
                                        <span class="ix-tag {{ $confirmed ? 'hue-green' : 'hue-amber' }}">{{ $item->status->label() }}</span>
                                        <span class="desk-go" aria-hidden="true">&rsaquo;</span>
                                    </li>
                                @endforeach
                            </ul>
                        </article>
                    @endforeach
                </div>
            </section>
        @endif

        @if ($hasSide)
            <div>
                @if ($moves->isNotEmpty())
                    <section class="dash-panel is-departures" aria-labelledby="day-moves">
                        <x-dash.panel-head id="day-moves" icon="departures" title="Leaving and coming back" sub="{{ $count($moves->count(), 'trip') }}" />
                        <ul class="desk-list">
                            @foreach ($moves as $booking)
                                @php
                                    $leaves = $booking->trip->start_date?->isSameDay($day);
                                    $returns = $booking->trip->end_date?->isSameDay($day);
                                @endphp
                                <li class="cd-row relative">
                                    <span class="cd-main">
                                        <a href="{{ route('bookings.show', $booking) }}" class="cd-place ix-link">{{ $booking->trip->destination }}</a>
                                        <span class="desk-context">{{ collect([$booking->customer->name, $booking->trip->travellers_count ? $count($booking->trip->travellers_count, 'traveller') : null])->filter()->join(' · ') }}</span>
                                    </span>
                                    <span class="ix-tag {{ $leaves ? 'hue-navy' : 'hue-slate' }}">{{ $leaves && $returns ? 'Day trip' : ($leaves ? 'Leaves' : 'Comes back') }}</span>
                                </li>
                            @endforeach
                        </ul>
                    </section>
                @endif

                @foreach ([
                    ['day-no', $groups->isEmpty() ? 'Not available' : 'Also not available', $otherRefusals, true],
                    ['day-free', 'Said they are free', $free, false],
                ] as [$id, $title, $list, $isNo])
                    @if ($list->isNotEmpty())
                        <section class="dash-panel is-departures" aria-labelledby="{{ $id }}">
                            <x-dash.panel-head :id="$id" icon="calendar" :title="$title" sub="{{ $count($list->count(), 'supplier') }}" />
                            <ul class="desk-list">
                                @foreach ($list as $note)
                                    <li class="cd-row relative {{ $isNo ? 'is-no' : '' }}">
                                        <span class="cd-main">
                                            <a href="{{ route('suppliers.show', $note->supplier) }}#not-available" class="desk-title ix-link cd-name">{{ $note->supplier->name }}</a>
                                            <span class="desk-context" title="{{ $note->notedLabel() }}">{{ collect([$note->supplier->type?->label(), $note->supplier->operating_location, $until($note)])->filter()->join(' · ') }}</span>
                                        </span>
                                        @if ($isNo) <span class="cd-no">{{ $said($note) }}</span> @endif
                                    </li>
                                @endforeach
                            </ul>
                        </section>
                    @endif
                @endforeach
            </div>
        @endif
    </div>
</div>
@endsection
