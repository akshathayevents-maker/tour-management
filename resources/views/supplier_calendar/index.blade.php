@extends('layouts.app')

@section('title', 'Supplier calendar')

@section('content')
    @php
        $eventBorder = [
            'confirmed' => '#16A36A', 'pending' => '#D99A28', 'requested' => '#D99A28', 'held' => '#D99A28',
            'unavailable' => '#64748B', 'available' => '#2F5FB3',
        ];
        $statusPill = [
            'confirmed' => ['bg' => '#EAFBF3', 'text' => '#159B72'],
            'pending' => ['bg' => '#FBF2E1', 'text' => '#B45309'],
            'requested' => ['bg' => '#FBF2E1', 'text' => '#B45309'],
            'held' => ['bg' => '#FBF2E1', 'text' => '#B45309'],
            'cancelled' => ['bg' => '#F3F0E8', 'text' => '#94A3B8'],
            'completed' => ['bg' => '#EAFBF3', 'text' => '#159B72'],
        ];
    @endphp

    {{-- Hero --}}
    <div class="relative overflow-hidden rounded-2xl mb-5 px-6 py-6 sm:px-8" style="background: linear-gradient(135deg, #101A33 0%, #172342 60%, #223058 100%);">
        <div class="relative flex flex-wrap items-start justify-between gap-5">
            <div>
                <p class="flex items-center gap-2 text-[11px] font-semibold uppercase tracking-[0.2em] mb-2" style="color: #D98262;">
                    <span class="h-px w-6" style="background: #D98262;"></span>
                    Supplier operations
                </p>
                <h1 class="text-[26px] sm:text-[30px] font-semibold tracking-tight text-white">Calendar overview</h1>
                <p class="mt-1.5 text-sm text-brand-200">{{ $anchor->format('F Y') }} &middot; {{ now()->format('D, d M Y') }}</p>
            </div>
            <div class="flex items-center gap-2">
                <a href="{{ route('suppliers.index') }}" class="rounded-md px-3 py-2 text-xs font-semibold text-white/90 hover:text-white" style="border: 1px solid rgba(255,255,255,0.18);">
                    Supplier directory
                </a>
                <button type="button" onclick="window.print()" class="rounded-md px-3 py-2 text-xs font-semibold text-white/90 hover:text-white" style="border: 1px solid rgba(255,255,255,0.18);">
                    Print
                </button>
                <a href="{{ route('bookings.index') }}" class="rounded-md px-3.5 py-2 text-xs font-semibold" style="background: #D98262; color: #fff;">
                    + View bookings
                </a>
            </div>
        </div>
    </div>

    {{-- A. Period overview — primary metrics (large, clickable to filter)
         then a hairline separator, then secondary metrics (smaller). One
         card, one clear date-range caption, instead of six identical
         boxes. --}}
    <div class="rounded-2xl bg-white mb-5 overflow-hidden" style="border: 1px solid #E7E2D6;">
        <div class="flex items-center justify-between px-5 py-2.5" style="background: #FAF9F5; border-bottom: 1px solid #E7E2D6;">
            <p class="text-xs font-semibold" style="color: #172342;">Period overview</p>
            <p class="text-xs" style="color: #94A3B8;">{{ $rangeStart->format('d M') }} &ndash; {{ $rangeEnd->format('d M Y') }}@if ($filtered), filters applied @endif</p>
        </div>
        <div class="grid grid-cols-3 divide-x" style="border-color: #F3F0E8;">
            @php
                $primary = [
                    ['key' => 'confirmed', 'label' => 'Confirmed bookings', 'value' => $kpis['confirmed'], 'color' => '#16A36A', 'show' => 'confirmed'],
                    ['key' => 'upcoming', 'label' => 'Upcoming commitments', 'value' => $kpis['upcoming'], 'color' => '#172342', 'show' => null],
                    ['key' => 'pending', 'label' => 'Pending confirmations', 'value' => $kpis['pending'], 'color' => '#B45309', 'show' => 'pending'],
                ];
            @endphp
            @foreach ($primary as $cell)
                @if ($cell['show'])
                    <a href="{{ request()->fullUrlWithQuery(['show' => [$cell['show']]]) }}" class="block px-5 py-4 hover:bg-[#FAF9F5]">
                        <p class="text-[11px] font-medium" style="color: #94A3B8;">{{ $cell['label'] }}</p>
                        <p class="mt-1 text-[28px] leading-none font-semibold tabular-nums" style="color: {{ $cell['color'] }};">{{ number_format($cell['value']) }}</p>
                    </a>
                @else
                    <div class="px-5 py-4">
                        <p class="text-[11px] font-medium" style="color: #94A3B8;">{{ $cell['label'] }}</p>
                        <p class="mt-1 text-[28px] leading-none font-semibold tabular-nums" style="color: {{ $cell['color'] }};">{{ number_format($cell['value']) }}</p>
                    </div>
                @endif
            @endforeach
        </div>
        <div class="grid grid-cols-3 divide-x" style="border-top: 1px solid #F3F0E8; border-color: #F3F0E8;">
            @php
                $secondary = [
                    ['label' => 'Marked not available', 'value' => number_format($kpis['blockings']), 'sub' => 'sold out, on leave, closed', 'color' => '#172342'],
                    ['label' => 'Active suppliers', 'value' => number_format($kpis['active_suppliers']), 'sub' => 'in the network', 'color' => '#172342'],
                    ['label' => 'Booked value', 'value' => number_format($kpis['revenue'], 0), 'sub' => 'this period, selling price', 'color' => '#172342'],
                ];
            @endphp
            @foreach ($secondary as $cell)
                <div class="px-5 py-3">
                    <p class="text-[10px] font-semibold uppercase tracking-wide" style="color: #94A3B8;">{{ $cell['label'] }}</p>
                    <p class="mt-0.5 text-base font-semibold tabular-nums" style="color: {{ $cell['color'] }};">{{ $cell['value'] }}</p>
                    <p class="text-[10px]" style="color: #94A3B8;">{{ $cell['sub'] }}</p>
                </div>
            @endforeach
        </div>
    </div>

    {{-- Today's operations --}}
    <div class="rounded-2xl bg-white mb-5 overflow-hidden" style="border: 1px solid #E7E2D6;">
        <div class="flex items-center justify-between px-5 py-3" style="border-bottom: 1px solid #F3F0E8;">
            <div class="flex items-center gap-2.5">
                <span class="text-sm font-semibold" style="color: #172342;">Today's operations</span>
                <span class="rounded-full px-2 py-0.5 text-[10px] font-semibold" style="background: #FBF2E1; color: #B45309;">{{ now()->format('D, d M') }}</span>
            </div>
            @if ($todaysEvents->isNotEmpty())
                <div class="flex items-center gap-4 text-xs" style="color: #718096;">
                    <span><span class="font-semibold tabular-nums" style="color: #172342;">{{ $kpis['today_count'] }}</span> {{ Str::plural('booking', $kpis['today_count']) }}</span>
                    <span><span class="font-semibold tabular-nums" style="color: #172342;">{{ number_format($kpis['today_revenue'], 0) }}</span> value</span>
                </div>
            @endif
        </div>
        @if ($todaysEvents->isEmpty() && $todaysBlockings->isEmpty())
            <div class="flex items-center gap-2.5 px-5 py-3.5">
                <span class="h-2 w-2 rounded-full shrink-0" style="background: #16A36A;"></span>
                <p class="text-sm font-medium" style="color: #172342;">You're clear for today</p>
                <p class="text-xs" style="color: #94A3B8;">No supplier commitments scheduled for {{ now()->format('d F') }}.</p>
            </div>
        @else
            <div class="divide-y max-h-72 overflow-y-auto" style="border-color: #F3F0E8;">
                @foreach ($todaysEvents as $event)
                    <a href="{{ $event['url'] }}" class="flex items-center gap-3 px-5 py-2.5 hover:bg-[#FAF9F5]">
                        <span class="h-2 w-2 rounded-full shrink-0" style="background: {{ $eventBorder[$event['status']] ?? '#718096' }};"></span>
                        <span class="text-sm font-medium" style="color: #172342;">{{ $event['title'] }}</span>
                        <span class="text-xs" style="color: #94A3B8;">{{ $event['subtitle'] }}</span>
                        <span class="ml-auto text-xs font-semibold shrink-0 rounded-full px-2 py-0.5" style="background: {{ ($statusPill[$event['status']] ?? ['bg' => '#F3F0E8'])['bg'] }}; color: {{ ($statusPill[$event['status']] ?? ['text' => '#718096'])['text'] }};">{{ $event['status_label'] }}</span>
                    </a>
                @endforeach
                @foreach ($todaysBlockings as $blocking)
                    <a href="{{ route('suppliers.show', $blocking->supplier) }}" class="flex items-center gap-3 px-5 py-2.5 hover:bg-[#FAF9F5]">
                        <span class="h-2 w-2 rounded-full shrink-0" style="background: {{ $eventBorder['unavailable'] }};"></span>
                        <s class="cal-no-name text-sm">{{ $blocking->supplier->name }}</s>
                        <span class="cal-no-tag ml-auto shrink-0">{{ $blocking->reason ?: 'Not available' }}</span>
                    </a>
                @endforeach
            </div>
        @endif
    </div>

    @include('supplier_calendar._filters')

    {{-- C. Calendar navigation — one cohesive bar: prev/today/next on the
         left, the title centred, the view switcher on the right. --}}
    <div class="flex flex-wrap items-center justify-between gap-2 rounded-xl bg-white mb-3 px-3 py-2.5" style="border: 1px solid #E7E2D6;">
        <div class="flex items-center gap-1.5">
            <a href="{{ request()->fullUrlWithQuery(['date' => $anchor->copy()->sub(match($view) { 'month' => '1 month', 'week' => '1 week', default => '30 days' })->toDateString()]) }}"
               class="rounded-md px-2.5 py-1.5 text-xs font-semibold hover:bg-[#FAF9F5]" style="border: 1px solid #E7E2D6; color: #172342;">&larr;</a>
            <a href="{{ request()->fullUrlWithQuery(['date' => now()->toDateString()]) }}"
               class="rounded-md px-3 py-1.5 text-xs font-semibold hover:bg-[#FAF9F5]" style="border: 1px solid #E7E2D6; color: #172342;">Today</a>
            <a href="{{ request()->fullUrlWithQuery(['date' => $anchor->copy()->add(match($view) { 'month' => '1 month', 'week' => '1 week', default => '30 days' })->toDateString()]) }}"
               class="rounded-md px-2.5 py-1.5 text-xs font-semibold hover:bg-[#FAF9F5]" style="border: 1px solid #E7E2D6; color: #172342;">&rarr;</a>
        </div>
        <h2 class="text-lg font-semibold tracking-tight" style="color: #172342;">
            @if ($view === 'agenda')
                {{ $rangeStart->format('d M Y') }} &ndash; {{ $rangeEnd->format('d M Y') }}
            @else
                {{ $anchor->format('F Y') }}
            @endif
        </h2>
        <div class="flex items-center gap-1 rounded-lg p-1" style="background: #FAF9F5;">
            @foreach (['month' => 'Month', 'week' => 'Week', 'day' => 'Day', 'agenda' => 'Agenda'] as $v => $label)
                <a href="{{ $v === 'day' ? route('supplier-calendar.day', ['date' => $anchor->toDateString(), ...$keep]) : request()->fullUrlWithQuery(['view' => $v]) }}"
                   class="rounded-md px-3 py-1.5 text-xs font-semibold"
                   style="{{ $view === $v ? 'background:#172342;color:#fff;' : 'color:#172342;' }}">{{ $label }}</a>
            @endforeach
        </div>
    </div>

    @if ($view === 'agenda')
        <div class="rounded-2xl bg-white overflow-hidden" style="border: 1px solid #E7E2D6;">
            @forelse ($days->filter(fn ($d) => $eventsByDate->has($d->toDateString())) as $day)
                <div class="px-5 py-3" style="border-top: 1px solid #E7E2D6;">
                    <p class="text-[11px] font-semibold uppercase tracking-wide mb-2" style="color: #94A3B8;"><a href="{{ route('supplier-calendar.day', ['date' => $day->toDateString(), ...$keep]) }}" class="hover:underline">{{ $day->format('D, d M Y') }} &rsaquo;</a></p>
                    <div class="space-y-1.5">
                        @foreach ($eventsByDate->get($day->toDateString()) as $event)
                            @if ($event['type'] === 'unavailable')
                                @include('supplier_calendar._not_available', ['large' => true])
                                @continue
                            @endif
                            <a href="{{ $event['url'] }}" class="flex items-center gap-2 rounded-lg px-3 py-2 text-sm hover:opacity-80" style="background: #F8F7F3;">
                                <span class="h-2 w-2 rounded-full shrink-0" style="background: {{ $eventBorder[$event['status']] ?? '#718096' }};"></span>
                                <span class="font-medium" style="color: #172342;">{{ $event['title'] }}</span>
                                <span style="color: #718096;">{{ $event['subtitle'] }}</span>
                                <span class="ml-auto text-xs font-semibold shrink-0" style="color: #718096;">{{ $event['status_label'] }}</span>
                            </a>
                        @endforeach
                    </div>
                </div>
            @empty
                <div class="px-6 py-14 text-center">
                    <p class="text-sm" style="color: #94A3B8;">No events in this 30-day window.</p>
                </div>
            @endforelse
        </div>
    @else
        {{-- Month / week grid — day number top-left, today as a filled
             dark badge, each event as a compact card with a colored left
             accent (status), bold title, muted subtitle + time line. --}}
        <div class="grid grid-cols-7 rounded-2xl bg-white overflow-hidden" style="border: 1px solid #E7E2D6;">
            @foreach (['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'] as $label)
                <div class="px-2 py-2.5 text-center text-[11px] font-semibold uppercase tracking-wide" style="color: #94A3B8; background: #FAF9F5; border-bottom: 1px solid #E7E2D6;">{{ $label }}</div>
            @endforeach
            @foreach ($days as $day)
                @php
                    $dayEvents = $eventsByDate->get($day->toDateString(), collect());
                    $isCurrentMonth = $day->isSameMonth($anchor);
                    // Counted apart, so a sold-out note and our bookings never hide each other.
                    $maxShown = $view === 'week' ? 6 : 2;
                    [$notices, $others] = $dayEvents->partition(fn ($event) => $event['type'] === 'unavailable');
                    // One thing on the date: go straight to it. More: open the day's page.
                    $total = $dayEvents->count();
                    $dayUrl = match ($total) {
                        0 => null,
                        1 => $dayEvents->first()['url'],
                        default => route('supplier-calendar.day', ['date' => $day->toDateString(), ...$keep]),
                    };
                    $dayLabel = $day->format('j F').', '.($total === 1 ? $dayEvents->first()['title'].', '.$dayEvents->first()['status_label'] : "{$total} items, open the day");
                    $numberStyle = 'color: '.($isCurrentMonth ? '#172342' : '#D7D2C2').';'.($day->isToday() ? 'background:#101A33;color:#fff;display:inline-flex;width:20px;height:20px;align-items:center;justify-content:center;border-radius:999px;' : '');
                    $hidden = max(0, $notices->count() - $maxShown) + max(0, $others->count() - $maxShown);
                @endphp
                <div class="cal-cell {{ $view === 'week' ? 'min-h-[260px]' : 'min-h-[132px]' }} px-1.5 py-1.5 align-top {{ $isCurrentMonth ? '' : 'bg-[#FAF9F5]' }}" style="border-right: 1px solid #E7E2D6; border-bottom: 1px solid #E7E2D6;">
                    <div class="flex items-center px-1 mb-1.5">
                        @if ($dayUrl)
                            <a href="{{ $dayUrl }}" class="cal-cell-link" aria-label="{{ $dayLabel }}"><span class="text-xs font-semibold" style="{{ $numberStyle }}">{{ $day->day }}</span></a>
                        @else
                            <span class="text-xs font-semibold" style="{{ $numberStyle }}">{{ $day->day }}</span>
                        @endif
                    </div>
                    <div class="space-y-1">
                        @foreach ($notices->take($maxShown) as $event)
                            @include('supplier_calendar._not_available', ['large' => false])
                        @endforeach
                        @foreach ($others->take($maxShown) as $event)
                            <div class="rounded-md px-1.5 py-1" style="background: #fff; border: 1px solid #EEE9DC; border-left: 2.5px solid {{ $eventBorder[$event['status']] ?? '#718096' }};">
                                <p class="truncate text-[11px] font-semibold" style="color: #172342;">{{ $event['title'] }}</p>
                                @if ($event['type'] === 'booking')
                                    <p class="truncate text-[10px]" style="color: #94A3B8;">{{ $event['subtitle'] }}</p>
                                @endif
                            </div>
                        @endforeach
                        @if ($hidden > 0)
                            <p class="text-[10px] px-1.5 font-medium" style="color: #B9693F;">+{{ $hidden }} more</p>
                        @endif
                    </div>
                </div>
            @endforeach
        </div>
    @endif
@endsection
