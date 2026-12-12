@extends('layouts.app')

@section('title', 'Customers')

@section('content')
    {{-- Premium workspace header — midnight navy, matching the dashboard hero,
         so Customers gets its own identity instead of the generic
         eyebrow+h1 pattern used on other index pages. --}}
    <div class="relative overflow-hidden rounded-2xl mb-6" style="background: #FFFFFF; border: 1px solid #E7E2D6; box-shadow: 0 1px 2px rgba(15,23,42,.04);">
        <div class="absolute -top-20 -left-16 h-64 w-64 rounded-full opacity-[0.05] blur-3xl" style="background: radial-gradient(circle, #D98262, transparent 70%);"></div>
        <svg class="absolute right-6 top-1/2 -translate-y-1/2 h-24 w-24 opacity-[0.07] hidden sm:block" viewBox="0 0 24 24" fill="none" stroke="#D98262" stroke-width="1"><circle cx="12" cy="12" r="10" /><path d="M16.24 7.76l-2.12 6.36-6.36 2.12 2.12-6.36 6.36-2.12z" /></svg>

        <div class="relative flex flex-wrap items-center justify-between gap-5 px-6 py-7 sm:px-8">
            <div class="max-w-xl">
                <p class="flex items-center gap-2 text-[11px] font-semibold uppercase tracking-[0.2em] mb-2" style="color: #D98262;">
                    <span class="h-px w-6" style="background: #D98262;"></span>
                    Customer Relationships
                </p>
                <h1 class="text-[26px] sm:text-[28px] font-semibold tracking-tight" style="color: #172342;">Customers</h1>
                <p class="mt-1.5 text-sm" style="color: #718096;">Every traveller's bookings, journeys and balances — in one workspace.</p>
                <div class="mt-3 inline-flex items-center gap-1.5 rounded-full px-3 py-1" style="background: rgba(255,255,255,.06); border: 1px solid rgba(255,255,255,.12);">
                    <span class="h-1.5 w-1.5 rounded-full" style="background: #16A36A;"></span>
                    <span class="text-xs font-medium" style="color: #718096;">{{ number_format($stats['total']) }} {{ Str::plural('customer', $stats['total']) }} total</span>
                </div>
            </div>
            <a href="{{ route('customers.create') }}"
               class="shrink-0 inline-flex items-center gap-1.5 rounded-lg px-4 py-2.5 text-sm font-semibold transition-transform hover:-translate-y-px"
               style="background: #D98262; color: #ffffff;">
                <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor"><path d="M10 3a1 1 0 011 1v5h5a1 1 0 110 2h-5v5a1 1 0 11-2 0v-5H4a1 1 0 110-2h5V4a1 1 0 011-1z" /></svg>
                Add customer
            </a>
        </div>
    </div>

    {{-- Stat cards --}}
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-3.5 mb-6">
        <a href="{{ route('customers.index') }}" class="block rounded-xl bg-white p-4 transition-shadow hover:shadow-md" style="border: 1px solid #E7E2D6;">
            <div class="flex items-center justify-between">
                <p class="text-[12.5px] font-medium" style="color: #718096;">Total customers</p>
                <span class="flex h-8 w-8 items-center justify-center rounded-lg" style="background: rgba(23,35,66,.07); color: #172342;">
                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="currentColor"><path fill-rule="evenodd" d="M8.25 6.75a3.75 3.75 0 117.5 0 3.75 3.75 0 01-7.5 0zM15.75 9.75a3 3 0 116 0 3 3 0 01-6 0zM2.25 9.75a3 3 0 116 0 3 3 0 01-6 0zM6.31 15.117A6.745 6.745 0 0112 12a6.745 6.745 0 016.709 7.498.75.75 0 01-.372.568A12.696 12.696 0 0112 21.75c-2.305 0-4.47-.612-6.337-1.684a.75.75 0 01-.372-.568 6.787 6.787 0 011.019-4.38z" clip-rule="evenodd" /></svg>
                </span>
            </div>
            <p class="mt-2.5 text-[26px] leading-none font-semibold tabular-nums" style="color: #172342;">{{ number_format($stats['total']) }}</p>
            <p class="mt-1.5 text-xs" style="color: #94A3B8;">{{ $stats['addedThisMonth'] }} added this month</p>
        </a>

        <a href="{{ route('customers.index', ['filter' => 'with_bookings']) }}" class="block rounded-xl bg-white p-4 transition-shadow hover:shadow-md" style="border: 1px solid #E7E2D6;">
            <div class="flex items-center justify-between">
                <p class="text-[12.5px] font-medium" style="color: #718096;">With bookings</p>
                <span class="flex h-8 w-8 items-center justify-center rounded-lg" style="background: rgba(217,130,98,.12); color: #D99A28;">
                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="currentColor"><path fill-rule="evenodd" d="M6.32 2.577a49.255 49.255 0 0111.36 0c1.497.174 2.57 1.46 2.57 2.93V21a.75.75 0 01-1.085.67L12 18.089l-7.165 3.583A.75.75 0 013.75 21V5.507c0-1.47 1.073-2.756 2.57-2.93z" clip-rule="evenodd" /></svg>
                </span>
            </div>
            <p class="mt-2.5 text-[26px] leading-none font-semibold tabular-nums" style="color: #172342;">{{ number_format($stats['withBookings']) }}</p>
            <p class="mt-1.5 text-xs" style="color: #94A3B8;">{{ $stats['withBookingsPct'] }}% of all customers</p>
        </a>

        <a href="{{ route('customers.index', ['filter' => 'upcoming_trips']) }}" class="block rounded-xl bg-white p-4 transition-shadow hover:shadow-md" style="border: 1px solid #E7E2D6;">
            <div class="flex items-center justify-between">
                <p class="text-[12.5px] font-medium" style="color: #718096;">Upcoming trips</p>
                <span class="flex h-8 w-8 items-center justify-center rounded-lg" style="background: rgba(21,155,114,.1); color: #16A36A;">
                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="currentColor"><path fill-rule="evenodd" d="M12 2.25a9.75 9.75 0 100 19.5 9.75 9.75 0 000-19.5zM12.75 7.5a.75.75 0 00-1.5 0v5c0 .27.144.518.378.651l3.5 2a.75.75 0 00.744-1.302l-3.122-1.784V7.5z" clip-rule="evenodd" /></svg>
                </span>
            </div>
            <p class="mt-2.5 text-[26px] leading-none font-semibold tabular-nums" style="color: #172342;">{{ number_format($stats['upcomingTrips']) }}</p>
            <p class="mt-1.5 text-xs truncate" style="color: #94A3B8;">
                {{ $stats['nextTravelDate'] ? 'Next departs '.\Illuminate\Support\Carbon::parse($stats['nextTravelDate'])->format('d M Y') : 'None scheduled' }}
            </p>
        </a>

        <a href="{{ route('customers.index', ['filter' => 'with_balance']) }}" class="block rounded-xl bg-white p-4 transition-shadow hover:shadow-md" style="border: 1px solid #E7E2D6;">
            <div class="flex items-center justify-between">
                <p class="text-[12.5px] font-medium" style="color: #718096;">Outstanding balances</p>
                <span class="flex h-8 w-8 items-center justify-center rounded-lg" style="background: {{ $stats['outstandingTotal'] > 0 ? 'rgba(217,130,98,.12)' : 'rgba(113,128,150,.1)' }}; color: {{ $stats['outstandingTotal'] > 0 ? '#D99A28' : '#718096' }};">
                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="currentColor"><path fill-rule="evenodd" d="M9.401 3.003c1.155-2 4.043-2 5.197 0l7.355 12.748c1.154 2-.29 4.5-2.599 4.5H4.645c-2.309 0-3.752-2.5-2.598-4.5L9.4 3.003zM12 8.25a.75.75 0 01.75.75v3.75a.75.75 0 01-1.5 0V9a.75.75 0 01.75-.75zm0 8.25a.75.75 0 100-1.5.75.75 0 000 1.5z" clip-rule="evenodd" /></svg>
                </span>
            </div>
            <p class="mt-2.5 text-[26px] leading-none font-semibold tabular-nums" style="color: {{ $stats['outstandingTotal'] > 0 ? '#D99A28' : '#172342' }};">{{ number_format($stats['outstandingTotal'], 0) }}</p>
            <p class="mt-1.5 text-xs" style="color: #94A3B8;">{{ $stats['withBalance'] }} {{ Str::plural('customer', $stats['withBalance']) }} due</p>
        </a>
    </div>

    {{-- Search + filters toolbar --}}
    <form method="GET" class="mb-6 flex flex-wrap items-center gap-2.5 rounded-xl bg-white px-4 py-3" style="border: 1px solid #E7E2D6;">
        <div class="relative flex-1 min-w-[240px]">
            <svg class="absolute left-3 top-1/2 -translate-y-1/2 h-4 w-4" style="color: #718096;" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M9 3.5a5.5 5.5 0 100 11 5.5 5.5 0 000-11zM2 9a7 7 0 1112.452 4.391l3.328 3.329a.75.75 0 11-1.06 1.06l-3.329-3.328A7 7 0 012 9z" clip-rule="evenodd" /></svg>
            <input type="search" name="q" value="{{ request('q') }}" placeholder="Search by name, phone or email…"
                   aria-label="Search customers by name, phone or email"
                   class="w-full rounded-lg pl-9 text-sm py-2.5 shadow-none"
                   style="border: 1.5px solid #E7E2D6;">
        </div>
        <select name="filter" onchange="this.form.submit()" aria-label="Filter customers" class="rounded-lg text-sm py-2.5 shadow-none" style="border: 1.5px solid #E7E2D6;">
            <option value="">All customers</option>
            <option value="with_bookings" @selected(request('filter') === 'with_bookings')>With bookings</option>
            <option value="upcoming_trips" @selected(request('filter') === 'upcoming_trips')>Upcoming trips</option>
            <option value="with_balance" @selected(request('filter') === 'with_balance')>Outstanding balance</option>
            <option value="recent" @selected(request('filter') === 'recent')>Added this month</option>
        </select>
        @if (request()->anyFilled(['q', 'filter']))
            <a href="{{ route('customers.index') }}" class="text-xs font-medium" style="color: #718096;">Clear</a>
        @endif
        <span class="ml-auto text-xs shrink-0" style="color: #718096;">{{ number_format($customers->total()) }} {{ Str::plural('result', $customers->total()) }}</span>
    </form>

    @if ($customers->isEmpty())
        <div class="rounded-2xl bg-white px-6 py-14 text-center" style="border: 1px dashed #E7E2D6;">
            <svg class="mx-auto h-11 w-11" style="color: #D98262;" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.4"><path stroke-linecap="round" stroke-linejoin="round" d="M15 19.128a9.38 9.38 0 002.625.372 9.337 9.337 0 004.121-.952 4.125 4.125 0 00-7.533-2.493M15 19.128v-.003c0-1.113-.285-2.16-.786-3.07M15 19.128v.106A12.318 12.318 0 018.624 21c-2.331 0-4.512-.645-6.374-1.766l-.001-.109a6.375 6.375 0 0111.964-3.07M12 6.375a3.375 3.375 0 11-6.75 0 3.375 3.375 0 016.75 0zm8.25 2.25a2.625 2.625 0 11-5.25 0 2.625 2.625 0 015.25 0z" /></svg>
            <h3 class="mt-4 text-base font-semibold" style="color: #172342;">
                {{ request()->anyFilled(['q', 'filter']) ? 'No customers match your search' : 'Your traveller list starts here' }}
            </h3>
            <p class="mt-1.5 text-sm max-w-sm mx-auto" style="color: #718096;">
                @if (request()->anyFilled(['q', 'filter']))
                    Try a different name, phone, email or filter.
                @else
                    Keep every customer relationship in one place, from the first enquiry to the final journey.
                @endif
            </p>
            @unless (request()->anyFilled(['q', 'filter']))
                <a href="{{ route('customers.create') }}" class="mt-5 inline-flex items-center gap-1.5 rounded-lg px-4 py-2.5 text-sm font-semibold" style="background: #172342; color: #fff;">
                    + Add customer
                </a>
            @endunless
        </div>
    @else
        {{-- Desktop: premium customer directory --}}
        <div class="hidden lg:block rounded-2xl bg-white overflow-hidden" style="border: 1px solid #E7E2D6;">
            <table class="w-full text-sm">
                <thead>
                    <tr class="text-left text-[11px] font-semibold uppercase tracking-wide" style="color: #172342; border-bottom: 1px solid #E7E2D6;">
                        <th class="py-3 pl-5 pr-3 font-semibold">Customer</th>
                        <th class="py-3 px-3 font-semibold">Travel</th>
                        <th class="py-3 px-3 font-semibold text-right">Booking value</th>
                        <th class="py-3 px-3 font-semibold text-right">Paid</th>
                        <th class="py-3 px-3 font-semibold text-right">Outstanding</th>
                        <th class="py-3 px-3 font-semibold">Customer since</th>
                        <th class="py-3 pl-3 pr-5 font-semibold text-right">Actions</th>
                    </tr>
                </thead>
                <tbody style="border-color: #E7E2D6;" class="divide-y">
                    @foreach ($customers as $customer)
                        @php $lastEnquiry = $customer->enquiries->first(); @endphp
                        <tr class="transition-colors hover:bg-[#F8F7F3] cursor-pointer" onclick="window.location='{{ route('customers.show', $customer) }}'">
                            <td class="py-3.5 pl-5 pr-3">
                                <div class="flex items-center gap-3">
                                    <x-avatar :name="$customer->name" />
                                    <div class="min-w-0">
                                        <p class="text-sm font-semibold truncate" style="color: #172342;">{{ $customer->name }}</p>
                                        <p class="text-xs truncate mt-0.5" style="color: #718096;">{{ $customer->phone }}@if ($customer->email) &middot; {{ $customer->email }} @endif</p>
                                        @if ($customer->city || $customer->country)
                                            <p class="text-[11px] truncate" style="color: #718096;">{{ collect([$customer->city, $customer->country])->filter()->join(', ') }}</p>
                                        @endif
                                    </div>
                                </div>
                            </td>
                            <td class="py-3.5 px-3 align-middle">
                                @if ($customer->upcomingTrip)
                                    <span class="inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-[11px] font-medium" style="background: rgba(21,155,114,.1); color: #16A36A;">Upcoming</span>
                                    <p class="text-xs mt-1 truncate max-w-[180px]" style="color: #172342;">{{ $customer->upcomingTrip->destination }}</p>
                                    <p class="text-[11px]" style="color: #718096;">{{ $customer->upcomingTrip->start_date->format('d M Y') }} &middot; {{ $customer->bookings_count }} {{ Str::plural('booking', $customer->bookings_count) }}</p>
                                @elseif ($lastEnquiry)
                                    <p class="text-xs truncate max-w-[180px]" style="color: #718096;">{{ $lastEnquiry->destination }}</p>
                                    <p class="text-[11px]" style="color: #718096;">Last enquiry &middot; {{ $lastEnquiry->created_at->format('d M Y') }}</p>
                                @else
                                    <span class="text-xs italic" style="color: #718096;">No activity yet</span>
                                @endif
                            </td>
                            <td class="py-3.5 px-3 text-right tabular-nums whitespace-nowrap align-middle font-semibold" style="color: #172342;">
                                {{ $customer->bookings_count > 0 ? number_format($customer->totalBookingValue, 0) : '—' }}
                            </td>
                            <td class="py-3.5 px-3 text-right tabular-nums whitespace-nowrap align-middle font-medium" style="color: #16A36A;">
                                {{ $customer->bookings_count > 0 ? number_format($customer->totalCollected, 0) : '—' }}
                            </td>
                            <td class="py-3.5 px-3 text-right whitespace-nowrap align-middle">
                                @if ($customer->outstandingBalance > 0)
                                    <span class="font-semibold tabular-nums" style="color: #D99A28;">{{ number_format($customer->outstandingBalance, 0) }}</span>
                                @else
                                    <span style="color: #D7D2C2;">—</span>
                                @endif
                            </td>
                            <td class="py-3.5 px-3 whitespace-nowrap align-middle text-xs" style="color: #718096;">{{ $customer->created_at->format('d M Y') }}</td>
                            <td class="py-3.5 pl-3 pr-5 text-right whitespace-nowrap align-middle" onclick="event.stopPropagation()">
                                <a href="{{ route('customers.show', $customer) }}" class="inline-flex items-center rounded-md px-2.5 py-1.5 text-xs font-semibold" style="background: rgba(23,35,66,.06); color: #172342;">View profile</a>
                                @can('update', $customer)
                                    <a href="{{ route('customers.edit', $customer) }}" class="ml-2 text-xs font-medium" style="color: #718096;">Edit</a>
                                @endcan
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        {{-- Mobile: premium customer cards --}}
        <div class="lg:hidden space-y-3">
            @foreach ($customers as $customer)
                @php $lastEnquiry = $customer->enquiries->first(); @endphp
                <div class="rounded-2xl bg-white overflow-hidden cursor-pointer" style="border: 1px solid #E7E2D6;" onclick="window.location='{{ route('customers.show', $customer) }}'">
                    <div class="flex items-start gap-3 p-4">
                        <x-avatar :name="$customer->name" size="lg" />
                        <div class="min-w-0 flex-1">
                            <p class="text-base font-semibold leading-tight truncate" style="color: #172342;">{{ $customer->name }}</p>
                            <p class="text-xs mt-1" style="color: #718096;">{{ $customer->phone }}</p>
                            @if ($customer->email)
                                <p class="text-xs mt-0.5 truncate" style="color: #718096;">{{ $customer->email }}</p>
                            @endif
                            <p class="text-[11px] mt-1.5" style="color: #718096;">Customer since {{ $customer->created_at->format('d M Y') }}</p>
                        </div>
                        @if ($customer->upcomingTrip)
                            <span class="shrink-0 rounded-full px-2 py-0.5 text-[11px] font-medium" style="background: rgba(21,155,114,.1); color: #16A36A;">Upcoming</span>
                        @elseif ($customer->outstandingBalance > 0)
                            <span class="shrink-0 rounded-full px-2 py-0.5 text-[11px] font-medium" style="background: rgba(217,130,98,.12); color: #D99A28;">Balance due</span>
                        @endif
                    </div>

                    <div class="mx-4 mb-4 rounded-xl px-3.5 py-3" style="background: #F8F7F3;">
                        @if ($customer->upcomingTrip)
                            <p class="text-sm font-semibold" style="color: #172342;">{{ $customer->upcomingTrip->destination }}</p>
                            <p class="text-xs mt-0.5" style="color: #718096;">Departs {{ $customer->upcomingTrip->start_date->format('d M Y') }} &middot; {{ $customer->bookings_count }} {{ Str::plural('booking', $customer->bookings_count) }}</p>
                        @elseif ($lastEnquiry)
                            <p class="text-xs font-medium" style="color: #718096;">Last enquiry &middot; {{ $lastEnquiry->destination }}</p>
                            <p class="text-[11px] mt-0.5" style="color: #718096;">{{ $lastEnquiry->created_at->format('d M Y') }}</p>
                        @else
                            <p class="text-xs italic" style="color: #718096;">No travel activity yet</p>
                        @endif
                    </div>

                    <div class="grid grid-cols-3" style="border-top: 1px solid #E7E2D6;">
                        <div class="px-3 py-3 text-center" style="border-right: 1px solid #E7E2D6;">
                            <p class="text-[10px] font-semibold uppercase tracking-wide" style="color: #172342;">Value</p>
                            <p class="text-sm font-semibold tabular-nums mt-1 truncate" style="color: #172342;">{{ $customer->bookings_count > 0 ? number_format($customer->totalBookingValue, 0) : '—' }}</p>
                        </div>
                        <div class="px-3 py-3 text-center" style="border-right: 1px solid #E7E2D6;">
                            <p class="text-[10px] font-semibold uppercase tracking-wide" style="color: #172342;">Paid</p>
                            <p class="text-sm font-semibold tabular-nums mt-1 truncate" style="color: #16A36A;">{{ $customer->bookings_count > 0 ? number_format($customer->totalCollected, 0) : '—' }}</p>
                        </div>
                        <div class="px-3 py-3 text-center">
                            <p class="text-[10px] font-semibold uppercase tracking-wide" style="color: #172342;">Outstanding</p>
                            <p class="text-sm font-semibold tabular-nums mt-1 truncate" style="color: {{ $customer->outstandingBalance > 0 ? '#D99A28' : '#D7D2C2' }};">{{ $customer->bookings_count > 0 ? number_format($customer->outstandingBalance, 0) : '—' }}</p>
                        </div>
                    </div>

                    <div class="flex items-center gap-2 p-3" style="border-top: 1px solid #E7E2D6;" onclick="event.stopPropagation()">
                        <a href="{{ route('customers.show', $customer) }}"
                           class="flex-1 inline-flex items-center justify-center rounded-lg text-sm font-semibold py-2.5"
                           style="background: #172342; color: #fff;">
                            View profile
                        </a>
                        @can('update', $customer)
                            <a href="{{ route('customers.edit', $customer) }}"
                               class="inline-flex items-center justify-center rounded-lg px-4 py-2.5 text-sm font-medium"
                               style="border: 1px solid #E7E2D6; color: #718096;">
                                Edit
                            </a>
                        @endcan
                    </div>
                </div>
            @endforeach
        </div>

        <div class="mt-5">{{ $customers->links() }}</div>
    @endif
@endsection
