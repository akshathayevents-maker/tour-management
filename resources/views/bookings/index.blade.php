@extends('layouts.app')

@section('title', 'Bookings')

@section('content')
    {{-- Workspace header — Meridian navy, matches Customers/Enquiries/Trips/Dashboard --}}
    <div class="relative overflow-hidden rounded-2xl mb-6" style="background: linear-gradient(135deg, #172342 0%, #101A33 100%); box-shadow: 0 10px 24px -14px rgba(16,26,51,.5);">
        <div class="absolute -top-20 -right-16 h-64 w-64 rounded-full opacity-[0.14] blur-3xl" style="background: radial-gradient(circle, #D7B98E, transparent 70%);"></div>

        <div class="relative flex flex-wrap items-center justify-between gap-5 px-6 py-6 sm:px-8">
            <div class="max-w-xl">
                <p class="flex items-center gap-2 text-[11px] font-semibold uppercase tracking-[0.2em] mb-2" style="color: #D7B98E;">
                    <span class="h-px w-6" style="background: #D7B98E;"></span>
                    Confirmed Journeys
                </p>
                <h1 class="text-[26px] sm:text-[28px] font-semibold tracking-tight text-white">Bookings</h1>
                <p class="mt-1.5 text-sm" style="color: #C7CEE3;">Manage confirmed journeys, payments and travel arrangements — {{ $confirmedCount }} confirmed right now.</p>
            </div>
            <a href="{{ route('bookings.create') }}"
               class="shrink-0 inline-flex items-center gap-1.5 rounded-lg px-4 py-2.5 text-sm font-semibold transition-transform hover:-translate-y-px"
               style="background: #D7B98E; color: #172342;">
                <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor"><path d="M10 3a1 1 0 011 1v5h5a1 1 0 110 2h-5v5a1 1 0 11-2 0v-5H4a1 1 0 110-2h5V4a1 1 0 011-1z" /></svg>
                New booking
            </a>
        </div>
    </div>

    {{-- Intelligence metrics — real data only --}}
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-3.5 mb-6">
        <a href="{{ route('bookings.index') }}" class="block rounded-xl bg-white p-4 transition-shadow hover:shadow-md" style="border: 1px solid #E7EAF0;">
            <div class="flex items-center justify-between">
                <p class="text-[12.5px] font-medium" style="color: #718096;">Total bookings</p>
                <span class="flex h-8 w-8 items-center justify-center rounded-lg" style="background: rgba(23,35,66,.07); color: #172342;">
                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="currentColor"><path d="M8.161 2.58a1.5 1.5 0 011.678 0l4.144 2.796 4.144-2.796a1.5 1.5 0 012.373 1.229v13.564a1.5 1.5 0 01-.878 1.363l-5.639 2.579a1.5 1.5 0 01-1.259 0L8.5 18.084l-4.144 2.796A1.5 1.5 0 012 19.65V6.087a1.5 1.5 0 01.878-1.363l5.283-2.144z" /></svg>
                </span>
            </div>
            <p class="mt-2.5 text-[26px] leading-none font-semibold tabular-nums" style="color: #172342;">{{ number_format($totalBookings) }}</p>
            <p class="mt-1.5 text-xs" style="color: #9b8f78;">All time</p>
        </a>

        <a href="{{ route('bookings.index', ['status' => 'confirmed']) }}" class="block rounded-xl bg-white p-4 transition-shadow hover:shadow-md" style="border: 1px solid #E7EAF0;">
            <div class="flex items-center justify-between">
                <p class="text-[12.5px] font-medium" style="color: #718096;">Confirmed</p>
                <span class="flex h-8 w-8 items-center justify-center rounded-lg" style="background: rgba(21,155,114,.1); color: #159B72;">
                    <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M16.704 4.153a.75.75 0 01.143 1.052l-8 10.5a.75.75 0 01-1.127.075l-4.5-4.5a.75.75 0 011.06-1.06l3.894 3.893 7.48-9.817a.75.75 0 011.05-.143z" clip-rule="evenodd" /></svg>
                </span>
            </div>
            <p class="mt-2.5 text-[26px] leading-none font-semibold tabular-nums" style="color: #172342;">{{ number_format($confirmedCount) }}</p>
            <p class="mt-1.5 text-xs" style="color: #9b8f78;">Being operated</p>
        </a>

        <a href="{{ route('bookings.index', ['balance' => 'outstanding']) }}" class="block rounded-xl bg-white p-4 transition-shadow hover:shadow-md" style="border: 1px solid #E7EAF0;">
            <div class="flex items-center justify-between">
                <p class="text-[12.5px] font-medium" style="color: #718096;">Outstanding balance</p>
                <span class="flex h-8 w-8 items-center justify-center rounded-lg" style="background: {{ $outstandingBalanceTotal > 0 ? 'rgba(217,130,98,.14)' : 'rgba(21,155,114,.1)' }}; color: {{ $outstandingBalanceTotal > 0 ? '#D98262' : '#159B72' }};">
                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="currentColor"><path fill-rule="evenodd" d="M9.401 3.003c1.155-2 4.043-2 5.197 0l7.355 12.748c1.154 2-.29 4.5-2.599 4.5H4.645c-2.309 0-3.752-2.5-2.598-4.5L9.4 3.003zM12 8.25a.75.75 0 01.75.75v3.75a.75.75 0 01-1.5 0V9a.75.75 0 01.75-.75zm0 8.25a.75.75 0 100-1.5.75.75 0 000 1.5z" clip-rule="evenodd" /></svg>
                </span>
            </div>
            <p class="mt-2.5 text-[26px] leading-none font-semibold tabular-nums" style="color: {{ $outstandingBalanceTotal > 0 ? '#D98262' : '#172342' }};">{{ number_format($outstandingBalanceTotal, 0) }}</p>
            <p class="mt-1.5 text-xs" style="color: #9b8f78;">{{ $outstandingBalanceCount }} {{ Str::plural('booking', $outstandingBalanceCount) }} due</p>
        </a>

        <a href="{{ route('bookings.index') }}" class="block rounded-xl bg-white p-4 transition-shadow hover:shadow-md" style="border: 1px solid #E7EAF0;">
            <div class="flex items-center justify-between">
                <p class="text-[12.5px] font-medium" style="color: #718096;">Supplier items pending</p>
                <span class="flex h-8 w-8 items-center justify-center rounded-lg" style="background: rgba(215,185,142,.18); color: #B9693F;">
                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="currentColor"><path fill-rule="evenodd" d="M15 19.128a9.38 9.38 0 002.625.372 9.337 9.337 0 004.121-.952 4.125 4.125 0 00-7.533-2.493M15 19.128v-.003c0-1.113-.285-2.16-.786-3.07M15 19.128v.106A12.318 12.318 0 018.624 21c-2.331 0-4.512-.645-6.374-1.766l-.001-.109a6.375 6.375 0 0111.964-3.07M12 6.375a3.375 3.375 0 11-6.75 0 3.375 3.375 0 016.75 0zm8.25 2.25a2.625 2.625 0 11-5.25 0 2.625 2.625 0 015.25 0z" clip-rule="evenodd" /></svg>
                </span>
            </div>
            <p class="mt-2.5 text-[26px] leading-none font-semibold tabular-nums" style="color: #172342;">{{ number_format($pendingSupplierItemsCount) }}</p>
            <p class="mt-1.5 text-xs" style="color: #9b8f78;">Awaiting supplier confirmation</p>
        </a>
    </div>

    {{-- Needs your attention --}}
    <div class="mb-6">
        <div class="flex items-center justify-between mb-2.5">
            <h3 class="text-sm font-semibold" style="color: #172342;">Needs your attention{{ $attentionTotal > 0 ? ' ('.$attentionTotal.')' : '' }}</h3>
        </div>
        <div class="rounded-2xl bg-white overflow-hidden" style="border: 1px solid #E7EAF0;">
            @forelse ($attentionItems as $booking)
                <a href="{{ route('bookings.show', $booking) }}" class="flex items-center gap-3 px-4 py-3 transition-colors hover:bg-[#F8F7F3]" style="border-top: 1px solid #E7EAF0;">
                    <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg" style="background: rgba(217,130,98,.14); color: #D98262;">
                        <svg class="h-4.5 w-4.5" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M9.401 3.003c1.155-2 4.043-2 5.197 0l7.355 12.748c1.154 2-.29 4.5-2.599 4.5H4.645c-2.309 0-3.752-2.5-2.598-4.5L9.4 3.003zM12 8.25a.75.75 0 01.75.75v3.75a.75.75 0 01-1.5 0V9a.75.75 0 01.75-.75zm0 8.25a.75.75 0 100-1.5.75.75 0 000 1.5z" clip-rule="evenodd" /></svg>
                    </span>
                    <div class="min-w-0 flex-1">
                        <p class="text-sm font-medium truncate" style="color: #172342;">{{ $booking->customer->name }} &middot; {{ $booking->trip->destination }}</p>
                        <p class="text-xs mt-0.5" style="color: #D98262;">
                            <span class="font-semibold">Balance due</span> &middot; {{ number_format($booking->amountRemaining(), 2) }}
                        </p>
                    </div>
                    <span class="shrink-0 rounded-md px-2.5 py-1 text-xs font-semibold" style="border: 1px solid #E7EAF0; color: #718096;">Open</span>
                </a>
            @empty
                <div class="flex items-center gap-3 px-4 py-6">
                    <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full" style="background: rgba(21,155,114,.1); color: #159B72;">
                        <svg class="h-5 w-5" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M16.704 4.153a.75.75 0 01.143 1.052l-8 10.5a.75.75 0 01-1.127.075l-4.5-4.5a.75.75 0 011.06-1.06l3.894 3.893 7.48-9.817a.75.75 0 011.05-.143z" clip-rule="evenodd" /></svg>
                    </span>
                    <div>
                        <p class="text-sm font-medium" style="color: #172342;">No outstanding balances</p>
                        <p class="text-xs" style="color: #718096;">Every confirmed booking is fully paid.</p>
                    </div>
                </div>
            @endforelse
            @if ($attentionTotal > $attentionShown)
                <a href="{{ route('bookings.index', ['balance' => 'outstanding']) }}" class="block text-center py-2.5 text-xs font-semibold" style="border-top: 1px solid #E7EAF0; color: #172342; background: #F8F7F3;">
                    +{{ $attentionTotal - $attentionShown }} more {{ Str::plural('booking', $attentionTotal - $attentionShown) }} with a balance due
                </a>
            @endif
        </div>
    </div>

    {{-- Status pipeline --}}
    <div class="mb-5 flex items-center gap-1 overflow-x-auto rounded-xl bg-white p-1.5" style="border: 1px solid #E7EAF0;">
        <a href="{{ request()->fullUrlWithQuery(['status' => null]) }}"
           class="shrink-0 rounded-lg px-4 py-2 text-[13px] font-semibold transition-colors"
           style="{{ ! request('status') ? 'background:#172342;color:#fff;' : 'color:#4A5568;' }}">
            All <span class="tabular-nums" style="opacity: {{ ! request('status') ? '0.75' : '0.55' }};">{{ $totalBookings }}</span>
        </a>
        @foreach ($statuses as $status)
            @php $isActive = request('status') === $status->value; $count = $statusCounts[$status->value] ?? 0; @endphp
            <a href="{{ request()->fullUrlWithQuery(['status' => $status->value]) }}"
               class="shrink-0 flex items-center gap-2 rounded-lg px-4 py-2 text-[13px] font-semibold transition-colors"
               style="{{ $isActive ? 'background:#172342;color:#fff;' : 'color:#4A5568;' }}">
                <span class="h-1.5 w-1.5 shrink-0 rounded-full" style="background: {{ $isActive ? '#D7B98E' : ($status->badgeColor() === 'slate' ? '#AEB7D1' : '#B9693F') }};"></span>
                {{ $status->label() }}
                <span class="tabular-nums" style="opacity: {{ $isActive ? '0.75' : '0.55' }};">{{ $count }}</span>
            </a>
        @endforeach
        @if (request()->filled('status'))
            <a href="{{ route('bookings.index') }}" class="shrink-0 ml-auto flex items-center rounded-lg px-3.5 py-2 text-xs font-semibold" style="color: #D98262;">Clear</a>
        @endif
    </div>

    {{-- Search --}}
    <form method="GET" class="mb-5 flex flex-wrap items-center gap-2.5 rounded-xl bg-white px-4 py-3" style="border: 1px solid #E7EAF0;">
        <input type="hidden" name="status" value="{{ request('status') }}">
        <div class="relative flex-1 min-w-[240px]">
            <svg class="absolute left-3 top-1/2 -translate-y-1/2 h-4 w-4" style="color: #AEB7D1;" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M9 3.5a5.5 5.5 0 100 11 5.5 5.5 0 000-11zM2 9a7 7 0 1112.452 4.391l3.328 3.329a.75.75 0 11-1.06 1.06l-3.329-3.328A7 7 0 012 9z" clip-rule="evenodd" /></svg>
            <input type="search" name="q" value="{{ request('q') }}" placeholder="Search by customer, phone, destination or booking #…"
                   aria-label="Search bookings by customer, phone, destination or reference"
                   class="w-full rounded-lg pl-9 text-sm py-2.5 shadow-none" style="border: 1.5px solid #E7EAF0;">
        </div>
        @if (request()->anyFilled(['q', 'balance']))
            <a href="{{ request()->fullUrlWithQuery(['q' => null, 'balance' => null]) }}" class="text-xs font-medium" style="color: #718096;">Clear</a>
        @endif
        <span class="ml-auto text-xs shrink-0" style="color: #718096;">{{ number_format($bookings->total()) }} {{ Str::plural('result', $bookings->total()) }}</span>
    </form>

    @if ($bookings->isEmpty())
        <div class="rounded-2xl bg-white px-6 py-14 text-center" style="border: 1px dashed #E7EAF0;">
            <svg class="mx-auto h-11 w-11" style="color: #D7B98E;" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.4"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75L11.25 15 15 9.75M21 12a9 9 0 11-18 0 9 9 0 0118 0z" /></svg>
            <h3 class="mt-4 text-base font-semibold" style="color: #172342;">
                @if (request()->anyFilled(['q', 'status', 'balance']))
                    No bookings match this view
                @else
                    Your bookings will appear here
                @endif
            </h3>
            <p class="mt-1.5 text-sm max-w-sm mx-auto" style="color: #718096;">
                @if (request()->anyFilled(['q', 'status', 'balance']))
                    Try a different search, stage or balance filter.
                @else
                    Once a customer confirms a trip, their booking will appear here with payment and journey details.
                @endif
            </p>
            @unless (request()->anyFilled(['q', 'status', 'balance']))
                <a href="{{ route('bookings.create') }}" class="mt-5 inline-flex items-center gap-1.5 rounded-lg px-4 py-2.5 text-sm font-semibold" style="background: #172342; color: #fff;">
                    + New booking
                </a>
            @endunless
        </div>
    @else
        {{-- Desktop: premium booking directory --}}
        <div class="hidden lg:block rounded-2xl bg-white overflow-hidden" style="border: 1px solid #E7EAF0;">
            <table class="w-full text-sm">
                <thead>
                    <tr class="text-left text-[11px] font-semibold uppercase tracking-wide" style="color: #4A5568; border-bottom: 1px solid #E7EAF0;">
                        <th class="py-3 pl-5 pr-3 font-semibold">Customer</th>
                        <th class="py-3 px-3 font-semibold">Journey</th>
                        <th class="py-3 px-3 font-semibold text-right">Value</th>
                        <th class="py-3 px-3 font-semibold text-right">Paid</th>
                        <th class="py-3 px-3 font-semibold text-right">Outstanding</th>
                        <th class="py-3 px-3 font-semibold">Status</th>
                        <th class="py-3 pl-3 pr-5 font-semibold text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y" style="border-color: #E7EAF0;">
                    @foreach ($bookings as $booking)
                        @php $total = $booking->totalSellPrice(); $paid = $booking->totalPaid(); $remaining = $booking->amountRemaining(); @endphp
                        <tr class="transition-colors hover:bg-[#F8F7F3]">
                            <td class="py-3.5 pl-5 pr-3">
                                <div class="flex items-center gap-3">
                                    <x-avatar :name="$booking->customer->name" />
                                    <div class="min-w-0">
                                        <p class="text-sm font-semibold truncate" style="color: #172342;">{{ $booking->customer->name }}</p>
                                        <p class="text-xs truncate mt-0.5" style="color: #718096;">#{{ $booking->id }} &middot; {{ $booking->created_at->format('d M Y') }}</p>
                                    </div>
                                </div>
                            </td>
                            <td class="py-3.5 px-3 align-middle">
                                <p class="text-xs font-medium truncate max-w-[200px]" style="color: #172342;">{{ $booking->trip->destination }}</p>
                                @if ($booking->trip->start_date)
                                    <p class="text-[11px] mt-0.5" style="color: #718096;">{{ $booking->trip->start_date->format('d M Y') }}@if ($booking->trip->end_date) &ndash; {{ $booking->trip->end_date->format('d M Y') }} @endif</p>
                                @endif
                            </td>
                            <td class="py-3.5 px-3 text-right tabular-nums whitespace-nowrap align-middle font-semibold" style="color: #172342;">
                                {{ $total > 0 ? number_format($total, 0) : '—' }}
                            </td>
                            <td class="py-3.5 px-3 text-right tabular-nums whitespace-nowrap align-middle font-medium" style="color: #159B72;">
                                {{ $total > 0 ? number_format($paid, 0) : '—' }}
                            </td>
                            <td class="py-3.5 px-3 text-right whitespace-nowrap align-middle">
                                @if ($remaining > 0)
                                    <span class="font-semibold tabular-nums" style="color: #D98262;">{{ number_format($remaining, 0) }}</span>
                                @elseif ($total > 0)
                                    <span style="color: #159B72;" class="text-xs font-medium">Paid</span>
                                @else
                                    <span style="color: #D7D2C2;">—</span>
                                @endif
                            </td>
                            <td class="py-3.5 px-3 align-middle">
                                <x-status-badge :color="$booking->status->badgeColor()" :label="$booking->status->label()" />
                            </td>
                            <td class="py-3.5 pl-3 pr-5 text-right whitespace-nowrap align-middle">
                                <a href="{{ route('bookings.show', $booking) }}" class="inline-flex items-center rounded-md px-2.5 py-1.5 text-xs font-semibold" style="background: rgba(23,35,66,.06); color: #172342;">View</a>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        {{-- Mobile: premium booking cards --}}
        <div class="lg:hidden space-y-3">
            @foreach ($bookings as $booking)
                @php $total = $booking->totalSellPrice(); $remaining = $booking->amountRemaining(); @endphp
                <div class="rounded-2xl bg-white overflow-hidden" style="border: 1px solid #E7EAF0;">
                    <div class="flex items-start gap-3 p-4">
                        <x-avatar :name="$booking->customer->name" />
                        <div class="min-w-0 flex-1">
                            <div class="flex items-center justify-between gap-2">
                                <p class="text-sm font-semibold truncate" style="color: #172342;">{{ $booking->customer->name }}</p>
                                <x-status-badge :color="$booking->status->badgeColor()" :label="$booking->status->label()" />
                            </div>
                            <p class="text-xs mt-0.5" style="color: #718096;">#{{ $booking->id }} &middot; {{ $booking->created_at->format('d M Y') }}</p>
                        </div>
                    </div>

                    <div class="mx-4 mb-3 rounded-xl px-3.5 py-3" style="background: #F8F7F3;">
                        <p class="text-sm font-semibold" style="color: #172342;">{{ $booking->trip->destination }}</p>
                        @if ($booking->trip->start_date)
                            <p class="text-xs mt-0.5" style="color: #718096;">{{ $booking->trip->start_date->format('d M Y') }}@if ($booking->trip->end_date) &ndash; {{ $booking->trip->end_date->format('d M Y') }} @endif</p>
                        @endif
                    </div>

                    @if ($total > 0)
                        <div class="grid grid-cols-3" style="border-top: 1px solid #E7EAF0;">
                            <div class="px-3 py-3 text-center" style="border-right: 1px solid #E7EAF0;">
                                <p class="text-[10px] font-semibold uppercase tracking-wide" style="color: #4A5568;">Value</p>
                                <p class="text-sm font-semibold tabular-nums mt-1" style="color: #172342;">{{ number_format($total, 0) }}</p>
                            </div>
                            <div class="px-3 py-3 text-center" style="border-right: 1px solid #E7EAF0;">
                                <p class="text-[10px] font-semibold uppercase tracking-wide" style="color: #4A5568;">Paid</p>
                                <p class="text-sm font-semibold tabular-nums mt-1" style="color: #159B72;">{{ number_format($booking->totalPaid(), 0) }}</p>
                            </div>
                            <div class="px-3 py-3 text-center">
                                <p class="text-[10px] font-semibold uppercase tracking-wide" style="color: #4A5568;">Outstanding</p>
                                <p class="text-sm font-semibold tabular-nums mt-1" style="color: {{ $remaining > 0 ? '#D98262' : '#D7D2C2' }};">{{ number_format($remaining, 0) }}</p>
                            </div>
                        </div>
                    @endif

                    <div class="flex items-center gap-2 p-3" style="border-top: 1px solid #E7EAF0;">
                        <a href="{{ route('bookings.show', $booking) }}"
                           class="flex-1 inline-flex items-center justify-center rounded-lg text-sm font-semibold py-2.5"
                           style="background: #172342; color: #fff;">
                            View booking
                        </a>
                    </div>
                </div>
            @endforeach
        </div>

        <div class="mt-5">{{ $bookings->links() }}</div>
    @endif
@endsection
