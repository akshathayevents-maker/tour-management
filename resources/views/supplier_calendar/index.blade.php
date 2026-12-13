@extends('layouts.app')

@section('title', 'Supplier calendar')

@section('content')
    @php
        $eventBorder = [
            'confirmed' => '#16A36A', 'pending' => '#D99A28', 'requested' => '#D99A28', 'held' => '#D99A28',
            'unavailable' => '#B91C1C', 'available' => '#16A36A',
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
            <p class="text-xs" style="color: #94A3B8;">{{ $rangeStart->format('d M') }} &ndash; {{ $rangeEnd->format('d M Y') }}</p>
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
                    ['label' => 'Marked not available', 'value' => number_format($kpis['blockings']), 'sub' => 'sold out, on leave, closed', 'color' => '#B91C1C'],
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
                    <span><span class="font-semibold tabular-nums" style="color: #172342;">{{ $kpis['today_count'] }}</span> bookings</span>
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
            <div class="divide-y" style="border-color: #F3F0E8;">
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
                        <span class="h-2 w-2 rounded-full shrink-0" style="background: #B91C1C;"></span>
                        <span class="text-sm font-medium" style="color: #172342;">{{ $blocking->supplier->name }}</span>
                        <span class="text-xs" style="color: #94A3B8;">{{ $blocking->reason ?: 'No reason given' }}</span>
                        <span class="ml-auto text-xs font-semibold shrink-0 rounded-full px-2 py-0.5" style="background: #FDE8E8; color: #B91C1C;">Not available</span>
                    </a>
                @endforeach
            </div>
        @endif
    </div>

    {{-- B. Filter toolbar + event visibility --}}
    <div class="rounded-xl bg-white mb-5 overflow-hidden" style="border: 1px solid #E7E2D6;">
        <form method="GET" class="px-4 py-3">
            <input type="hidden" name="view" value="{{ $view }}">
            <div class="flex flex-wrap items-center gap-x-5 gap-y-2">
                <div class="flex flex-wrap items-center gap-2">
                    <select name="supplier_id" onchange="this.form.submit()" class="rounded-md text-xs py-1.5 shadow-none" style="border: 1px solid #E7E2D6;">
                        <option value="">Supplier</option>
                        @foreach ($suppliers as $supplier)
                            <option value="{{ $supplier->id }}" @selected(request('supplier_id') == $supplier->id)>{{ $supplier->name }}</option>
                        @endforeach
                    </select>
                    <select name="category" onchange="this.form.submit()" class="rounded-md text-xs py-1.5 shadow-none" style="border: 1px solid #E7E2D6;">
                        <option value="">Category</option>
                        @foreach ($categories as $category)
                            <option value="{{ $category->value }}" @selected(request('category') === $category->value)>{{ $category->label() }}</option>
                        @endforeach
                    </select>
                    <select name="customer_id" onchange="this.form.submit()" class="rounded-md text-xs py-1.5 shadow-none" style="border: 1px solid #E7E2D6;">
                        <option value="">Customer</option>
                        @foreach ($customers as $customer)
                            <option value="{{ $customer->id }}" @selected(request('customer_id') == $customer->id)>{{ $customer->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="flex flex-wrap items-center gap-2 ml-0 sm:ml-auto">
                    <select name="booking_status" onchange="this.form.submit()" class="rounded-md text-xs py-1.5 shadow-none" style="border: 1px solid #E7E2D6;">
                        <option value="">Booking status</option>
                        @foreach ($bookingStatuses as $status)
                            <option value="{{ $status->value }}" @selected(request('booking_status') === $status->value)>{{ $status->label() }}</option>
                        @endforeach
                    </select>
                    <input type="text" name="destination" value="{{ request('destination') }}" placeholder="Destination…"
                           onchange="this.form.submit()" class="rounded-md text-xs py-1.5 shadow-none w-28" style="border: 1px solid #E7E2D6;">
                    @if (request()->anyFilled(['supplier_id', 'category', 'customer_id', 'booking_status', 'destination']))
                        <a href="{{ request()->fullUrlWithQuery(['supplier_id' => null, 'category' => null, 'customer_id' => null, 'booking_status' => null, 'destination' => null]) }}"
                           class="text-[11px] font-semibold" style="color: #B9693F;">Clear filters</a>
                    @endif
                </div>
            </div>

            @php
                $activeChips = array_filter([
                    request('supplier_id') ? ['key' => 'supplier_id', 'label' => 'Supplier: '.($suppliers->firstWhere('id', request('supplier_id'))?->name ?? '—')] : null,
                    request('category') ? ['key' => 'category', 'label' => 'Category: '.collect($categories)->first(fn ($c) => $c->value === request('category'))?->label()] : null,
                    request('customer_id') ? ['key' => 'customer_id', 'label' => 'Customer: '.($customers->firstWhere('id', request('customer_id'))?->name ?? '—')] : null,
                    request('booking_status') ? ['key' => 'booking_status', 'label' => 'Status: '.collect($bookingStatuses)->first(fn ($s) => $s->value === request('booking_status'))?->label()] : null,
                    request('destination') ? ['key' => 'destination', 'label' => 'Destination: '.request('destination')] : null,
                ]);
            @endphp
            @if (count($activeChips) > 0)
                <div class="flex flex-wrap items-center gap-1.5 mt-2.5 pt-2.5" style="border-top: 1px solid #F3F0E8;">
                    @foreach ($activeChips as $chip)
                        <a href="{{ request()->fullUrlWithQuery([$chip['key'] => null]) }}"
                           class="inline-flex items-center gap-1 rounded-full px-2.5 py-1 text-[11px] font-medium" style="background: #F3F0E8; color: #172342;">
                            {{ $chip['label'] }} <span style="color: #94A3B8;">&times;</span>
                        </a>
                    @endforeach
                    <span class="text-[11px] ml-1" style="color: #94A3B8;">{{ $resultCount }} {{ Str::plural('result', $resultCount) }}</span>
                </div>
            @endif

            <div class="flex flex-wrap items-center gap-3 mt-2.5 pt-2.5 text-xs" style="border-top: 1px solid #F3F0E8;">
                <span class="font-semibold uppercase tracking-wide text-[10px]" style="color: #94A3B8;">Show on calendar</span>
                @foreach (['confirmed' => 'Confirmed bookings', 'pending' => 'Pending allocations', 'unavailable' => 'Supplier not available', 'available' => 'Supplier available'] as $key => $label)
                    <label class="inline-flex items-center gap-1.5 cursor-pointer rounded-full px-2.5 py-1" style="{{ in_array($key, $show) ? 'background:'.$eventBorder[$key].'1A;' : 'background:#F3F0E8;' }}">
                        <input type="checkbox" name="show[]" value="{{ $key }}" onchange="this.form.submit()" @checked(in_array($key, $show)) class="sr-only">
                        <span class="h-1.5 w-1.5 rounded-full" style="background: {{ $eventBorder[$key] }};"></span>
                        <span style="color: {{ in_array($key, $show) ? $eventBorder[$key] : '#94A3B8' }};">{{ $label }}</span>
                    </label>
                @endforeach
            </div>
        </form>
    </div>

    {{-- C. Calendar navigation — one cohesive bar: prev/today/next on the
         left, the title centred, the view switcher on the right. --}}
    <div class="flex items-center justify-between rounded-xl bg-white mb-3 px-3 py-2.5" style="border: 1px solid #E7E2D6;">
        <div class="flex items-center gap-1.5">
            <a href="{{ request()->fullUrlWithQuery(['date' => $anchor->copy()->sub(match($view) { 'month' => '1 month', 'week' => '1 week', 'day' => '1 day', default => '30 days' })->toDateString()]) }}"
               class="rounded-md px-2.5 py-1.5 text-xs font-semibold hover:bg-[#FAF9F5]" style="border: 1px solid #E7E2D6; color: #172342;">&larr;</a>
            <a href="{{ request()->fullUrlWithQuery(['date' => now()->toDateString()]) }}"
               class="rounded-md px-3 py-1.5 text-xs font-semibold hover:bg-[#FAF9F5]" style="border: 1px solid #E7E2D6; color: #172342;">Today</a>
            <a href="{{ request()->fullUrlWithQuery(['date' => $anchor->copy()->add(match($view) { 'month' => '1 month', 'week' => '1 week', 'day' => '1 day', default => '30 days' })->toDateString()]) }}"
               class="rounded-md px-2.5 py-1.5 text-xs font-semibold hover:bg-[#FAF9F5]" style="border: 1px solid #E7E2D6; color: #172342;">&rarr;</a>
        </div>
        <h2 class="text-lg font-semibold tracking-tight" style="color: #172342;">
            @if ($view === 'agenda')
                {{ $rangeStart->format('d M Y') }} &ndash; {{ $rangeEnd->format('d M Y') }}
            @elseif ($view === 'day')
                {{ $anchor->format('D, d M Y') }}
            @else
                {{ $anchor->format('F Y') }}
            @endif
        </h2>
        <div class="flex items-center gap-1 rounded-lg p-1" style="background: #FAF9F5;">
            @foreach (['month' => 'Month', 'week' => 'Week', 'day' => 'Day', 'agenda' => 'Agenda'] as $v => $label)
                <a href="{{ request()->fullUrlWithQuery(['view' => $v, 'date' => null]) }}"
                   class="rounded-md px-3 py-1.5 text-xs font-semibold"
                   style="{{ $view === $v ? 'background:#172342;color:#fff;' : 'color:#172342;' }}">{{ $label }}</a>
            @endforeach
        </div>
    </div>

    @if ($view === 'agenda')
        <div class="rounded-2xl bg-white overflow-hidden" style="border: 1px solid #E7E2D6;">
            @forelse ($days->filter(fn ($d) => $eventsByDate->has($d->toDateString())) as $day)
                <div class="px-5 py-3" style="border-top: 1px solid #E7E2D6;">
                    <p class="text-[11px] font-semibold uppercase tracking-wide mb-2" style="color: #94A3B8;">{{ $day->format('D, d M Y') }}</p>
                    <div class="space-y-1.5">
                        @foreach ($eventsByDate->get($day->toDateString()) as $event)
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
    @elseif ($view === 'day')
        @php $dayEvents = $eventsByDate->get($anchor->toDateString(), collect()); @endphp
        <div class="rounded-2xl bg-white overflow-hidden" style="border: 1px solid #E7E2D6;">
            @forelse ($dayEvents as $event)
                <a href="{{ $event['url'] }}" class="flex items-start gap-3 px-5 py-3 hover:bg-[#FAF9F5]" style="border-top: 1px solid #F3F0E8;">
                    <span class="w-1 self-stretch rounded-full shrink-0" style="background: {{ $eventBorder[$event['status']] ?? '#718096' }};"></span>
                    <div class="flex-1 min-w-0">
                        <p class="text-sm font-semibold" style="color: #172342;">{{ $event['title'] }}</p>
                        <p class="text-xs mt-0.5" style="color: #94A3B8;">{{ $event['subtitle'] }}</p>
                        <p class="text-xs mt-0.5" style="color: #94A3B8;">{{ $event['time_label'] }}</p>
                    </div>
                    <span class="text-xs font-semibold shrink-0 rounded-full px-2 py-0.5" style="background: {{ ($statusPill[$event['status']] ?? ['bg' => '#F3F0E8'])['bg'] }}; color: {{ ($statusPill[$event['status']] ?? ['text' => '#718096'])['text'] }};">{{ $event['status_label'] }}</span>
                </a>
            @empty
                <div class="px-6 py-14 text-center">
                    <p class="text-sm" style="color: #94A3B8;">No events on {{ $anchor->format('d M Y') }}.</p>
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
                    $maxShown = $view === 'week' ? 6 : 2;
                @endphp
                <div class="{{ $view === 'week' ? 'min-h-[260px]' : 'min-h-[132px]' }} px-1.5 py-1.5 align-top {{ $isCurrentMonth ? '' : 'bg-[#FAF9F5]' }}" style="border-right: 1px solid #E7E2D6; border-bottom: 1px solid #E7E2D6;">
                    <div class="flex items-center px-1 mb-1.5">
                        <span class="text-xs font-semibold" style="color: {{ $isCurrentMonth ? '#172342' : '#D7D2C2'; }} {{ $day->isToday() ? 'background:#101A33;color:#fff;display:inline-flex;width:20px;height:20px;align-items:center;justify-content:center;border-radius:999px;' : '' }}">{{ $day->day }}</span>
                    </div>
                    <div class="space-y-1">
                        @foreach ($dayEvents->take($maxShown) as $event)
                            <a href="{{ $event['url'] }}" class="block rounded-md px-1.5 py-1 hover:opacity-80" style="background: #fff; border: 1px solid #EEE9DC; border-left: 2.5px solid {{ $eventBorder[$event['status']] ?? '#718096' }};" title="{{ $event['title'] }} — {{ $event['subtitle'] }}">
                                <p class="truncate text-[11px] font-semibold" style="color: #172342;">{{ $event['title'] }}</p>
                                @if ($event['family'] === 'bookings')
                                    <p class="truncate text-[10px]" style="color: #94A3B8;">{{ $event['subtitle'] }}</p>
                                @endif
                            </a>
                        @endforeach
                        @if ($dayEvents->count() > $maxShown)
                            <a href="{{ request()->fullUrlWithQuery(['view' => 'day', 'date' => $day->toDateString()]) }}" class="block text-[10px] px-1.5 font-medium" style="color: #B9693F;">+{{ $dayEvents->count() - $maxShown }} more</a>
                        @endif
                    </div>
                </div>
            @endforeach
        </div>
    @endif
@endsection
