@extends('layouts.app')

@section('title', 'Trips')

@section('content')
    {{-- Workspace header — Meridian navy, matches Customers/Enquiries/Dashboard --}}
    <div class="relative overflow-hidden rounded-2xl mb-6" style="background: linear-gradient(135deg, #172342 0%, #101A33 100%); box-shadow: 0 10px 24px -14px rgba(16,26,51,.5);">
        <div class="absolute -top-20 -right-16 h-64 w-64 rounded-full opacity-[0.14] blur-3xl" style="background: radial-gradient(circle, #D7B98E, transparent 70%);"></div>

        <div class="relative flex flex-wrap items-center justify-between gap-5 px-6 py-6 sm:px-8">
            <div class="max-w-xl">
                <p class="flex items-center gap-2 text-[11px] font-semibold uppercase tracking-[0.2em] mb-2" style="color: #D7B98E;">
                    <span class="h-px w-6" style="background: #D7B98E;"></span>
                    Journeys In Motion
                </p>
                <h1 class="text-[26px] sm:text-[28px] font-semibold tracking-tight text-white">Trips</h1>
                <p class="mt-1.5 text-sm" style="color: #C7CEE3;">Manage customer journeys, travel dates and trip operations — {{ $activeTrips }} active right now.</p>
            </div>
            <a href="{{ route('trips.create') }}"
               class="shrink-0 inline-flex items-center gap-1.5 rounded-lg px-4 py-2.5 text-sm font-semibold transition-transform hover:-translate-y-px"
               style="background: #D7B98E; color: #172342;">
                <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor"><path d="M10 3a1 1 0 011 1v5h5a1 1 0 110 2h-5v5a1 1 0 11-2 0v-5H4a1 1 0 110-2h5V4a1 1 0 011-1z" /></svg>
                Create trip
            </a>
        </div>
    </div>

    {{-- Intelligence metrics — real data only --}}
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-3.5 mb-6">
        <a href="{{ route('trips.index') }}" class="block rounded-xl bg-white p-4 transition-shadow hover:shadow-md" style="border: 1px solid #E7EAF0;">
            <div class="flex items-center justify-between">
                <p class="text-[12.5px] font-medium" style="color: #718096;">Active trips</p>
                <span class="flex h-8 w-8 items-center justify-center rounded-lg" style="background: rgba(23,35,66,.07); color: #172342;">
                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="currentColor"><path d="M8.161 2.58a1.5 1.5 0 011.678 0l4.144 2.796 4.144-2.796a1.5 1.5 0 012.373 1.229v13.564a1.5 1.5 0 01-.878 1.363l-5.639 2.579a1.5 1.5 0 01-1.259 0L8.5 18.084l-4.144 2.796A1.5 1.5 0 012 19.65V6.087a1.5 1.5 0 01.878-1.363l5.283-2.144z" /></svg>
                </span>
            </div>
            <p class="mt-2.5 text-[26px] leading-none font-semibold tabular-nums" style="color: #172342;">{{ number_format($activeTrips) }}</p>
            <p class="mt-1.5 text-xs" style="color: #9b8f78;">Planning or ready</p>
        </a>

        <a href="{{ route('trips.index') }}" class="block rounded-xl bg-white p-4 transition-shadow hover:shadow-md" style="border: 1px solid #E7EAF0;">
            <div class="flex items-center justify-between">
                <p class="text-[12.5px] font-medium" style="color: #718096;">Departing soon</p>
                <span class="flex h-8 w-8 items-center justify-center rounded-lg" style="background: rgba(21,155,114,.1); color: #159B72;">
                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="currentColor"><path fill-rule="evenodd" d="M12 2.25a9.75 9.75 0 100 19.5 9.75 9.75 0 000-19.5zM12.75 7.5a.75.75 0 00-1.5 0v5c0 .27.144.518.378.651l3.5 2a.75.75 0 00.744-1.302l-3.122-1.784V7.5z" clip-rule="evenodd" /></svg>
                </span>
            </div>
            <p class="mt-2.5 text-[26px] leading-none font-semibold tabular-nums" style="color: #172342;">{{ number_format($departingSoonCount) }}</p>
            <p class="mt-1.5 text-xs" style="color: #9b8f78;">Travelling within 7 days</p>
        </a>

        <a href="{{ route('trips.index', ['readiness' => 'missing_itinerary']) }}" class="block rounded-xl bg-white p-4 transition-shadow hover:shadow-md" style="border: 1px solid #E7EAF0;">
            <div class="flex items-center justify-between">
                <p class="text-[12.5px] font-medium" style="color: #718096;">Missing itinerary</p>
                <span class="flex h-8 w-8 items-center justify-center rounded-lg" style="background: {{ $missingItineraryCount > 0 ? 'rgba(217,130,98,.14)' : 'rgba(21,155,114,.1)' }}; color: {{ $missingItineraryCount > 0 ? '#D98262' : '#159B72' }};">
                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="currentColor"><path fill-rule="evenodd" d="M5.625 1.5c-1.036 0-1.875.84-1.875 1.875v17.25c0 1.035.84 1.875 1.875 1.875h12.75c1.035 0 1.875-.84 1.875-1.875V12.75A3.75 3.75 0 0016.5 9h-1.875a1.875 1.875 0 01-1.875-1.875V5.25A3.75 3.75 0 009 1.5H5.625z" clip-rule="evenodd" /></svg>
                </span>
            </div>
            <p class="mt-2.5 text-[26px] leading-none font-semibold tabular-nums" style="color: {{ $missingItineraryCount > 0 ? '#D98262' : '#172342' }};">{{ number_format($missingItineraryCount) }}</p>
            <p class="mt-1.5 text-xs" style="color: #9b8f78;">Ready trips with no plan yet</p>
        </a>

        <a href="{{ route('trips.index') }}" class="block rounded-xl bg-white p-4 transition-shadow hover:shadow-md" style="border: 1px solid #E7EAF0;">
            <div class="flex items-center justify-between">
                <p class="text-[12.5px] font-medium" style="color: #718096;">Overdue follow-ups</p>
                <span class="flex h-8 w-8 items-center justify-center rounded-lg" style="background: {{ $overdueFollowUpCount > 0 ? 'rgba(217,130,98,.14)' : 'rgba(21,155,114,.1)' }}; color: {{ $overdueFollowUpCount > 0 ? '#D98262' : '#159B72' }};">
                    <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M18 10a8 8 0 11-16 0 8 8 0 0116 0zm-7-4a1 1 0 10-2 0v4c0 .225.12.433.315.546l3.25 1.875a1 1 0 00.97-1.75L11 9.42V6z" clip-rule="evenodd" /></svg>
                </span>
            </div>
            <p class="mt-2.5 text-[26px] leading-none font-semibold tabular-nums" style="color: {{ $overdueFollowUpCount > 0 ? '#D98262' : '#172342' }};">{{ number_format($overdueFollowUpCount) }}</p>
            <p class="mt-1.5 text-xs" style="color: #9b8f78;">{{ $overdueFollowUpCount > 0 ? 'Needs action now' : 'All caught up' }}</p>
        </a>
    </div>

    {{-- Needs your attention --}}
    <div class="mb-6">
        <div class="flex items-center justify-between mb-2.5">
            <h3 class="text-sm font-semibold" style="color: #172342;">Needs your attention{{ $attentionTotal > 0 ? ' ('.$attentionTotal.')' : '' }}</h3>
        </div>
        <div class="rounded-2xl bg-white overflow-hidden" style="border: 1px solid #E7EAF0;">
            @forelse ($attentionItems as $row)
                <a href="{{ route('trips.show', $row['trip']) }}" class="flex items-center gap-3 px-4 py-3 transition-colors hover:bg-[#F8F7F3]" style="border-top: 1px solid #E7EAF0;">
                    @if ($row['type'] === 'missing_itinerary')
                        <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg" style="background: rgba(215,185,142,.18); color: #B9693F;">
                            <svg class="h-4.5 w-4.5" viewBox="0 0 24 24" fill="currentColor"><path fill-rule="evenodd" d="M5.625 1.5c-1.036 0-1.875.84-1.875 1.875v17.25c0 1.035.84 1.875 1.875 1.875h12.75c1.035 0 1.875-.84 1.875-1.875V12.75A3.75 3.75 0 0016.5 9h-1.875a1.875 1.875 0 01-1.875-1.875V5.25A3.75 3.75 0 009 1.5H5.625z" clip-rule="evenodd" /></svg>
                        </span>
                        <div class="min-w-0 flex-1">
                            <p class="text-sm font-medium truncate" style="color: #172342;">{{ $row['trip']->customer->name }} &middot; {{ $row['trip']->destination }}</p>
                            <p class="text-xs mt-0.5" style="color: #B9693F;">
                                <span class="font-semibold">No itinerary yet</span> &middot; departs {{ $row['trip']->start_date->format('d M Y') }}
                            </p>
                        </div>
                    @else
                        @php $followUp = $row['followUp']; @endphp
                        <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg" style="background: rgba(217,130,98,.14); color: #D98262;">
                            <svg class="h-4.5 w-4.5" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm.75-13a.75.75 0 00-1.5 0v4.638c0 .225.12.433.315.546l3.25 1.875a.75.75 0 00.75-1.3L10.75 9.06V5z" clip-rule="evenodd" /></svg>
                        </span>
                        <div class="min-w-0 flex-1">
                            <p class="text-sm font-medium truncate" style="color: #172342;">{{ $row['trip']->customer->name }} &middot; {{ $row['trip']->destination }}</p>
                            <p class="text-xs mt-0.5" style="color: #D98262;">
                                <span class="font-semibold">Overdue follow-up</span> &middot; {{ $followUp->due_at->format('d M, g:i A') }}
                                @if ($followUp->reason) &middot; {{ $followUp->reason }} @endif
                            </p>
                        </div>
                    @endif
                    <span class="shrink-0 rounded-md px-2.5 py-1 text-xs font-semibold" style="border: 1px solid #E7EAF0; color: #718096;">Open</span>
                </a>
            @empty
                <div class="flex items-center gap-3 px-4 py-6">
                    <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full" style="background: rgba(21,155,114,.1); color: #159B72;">
                        <svg class="h-5 w-5" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M16.704 4.153a.75.75 0 01.143 1.052l-8 10.5a.75.75 0 01-1.127.075l-4.5-4.5a.75.75 0 011.06-1.06l3.894 3.893 7.48-9.817a.75.75 0 011.05-.143z" clip-rule="evenodd" /></svg>
                    </span>
                    <div>
                        <p class="text-sm font-medium" style="color: #172342;">All journeys are on track</p>
                        <p class="text-xs" style="color: #718096;">No missing itineraries or overdue follow-ups.</p>
                    </div>
                </div>
            @endforelse
            @if ($attentionTotal > $attentionShown)
                <a href="{{ route('trips.index', ['readiness' => 'missing_itinerary']) }}" class="block text-center py-2.5 text-xs font-semibold" style="border-top: 1px solid #E7EAF0; color: #172342; background: #F8F7F3;">
                    +{{ $attentionTotal - $attentionShown }} more {{ Str::plural('item', $attentionTotal - $attentionShown) }}
                </a>
            @endif
        </div>
    </div>

    {{-- Status pipeline --}}
    <div class="mb-5 flex items-center gap-1 overflow-x-auto rounded-xl bg-white p-1.5" style="border: 1px solid #E7EAF0;">
        <a href="{{ request()->fullUrlWithQuery(['status' => null]) }}"
           class="shrink-0 rounded-lg px-4 py-2 text-[13px] font-semibold transition-colors"
           style="{{ ! request('status') ? 'background:#172342;color:#fff;' : 'color:#4A5568;' }}">
            All <span class="tabular-nums" style="opacity: {{ ! request('status') ? '0.75' : '0.55' }};">{{ $totalTrips }}</span>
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
            <a href="{{ route('trips.index') }}" class="shrink-0 ml-auto flex items-center rounded-lg px-3.5 py-2 text-xs font-semibold" style="color: #D98262;">Clear</a>
        @endif
    </div>

    {{-- Search --}}
    <form method="GET" class="mb-5 flex flex-wrap items-center gap-2.5 rounded-xl bg-white px-4 py-3" style="border: 1px solid #E7EAF0;">
        <input type="hidden" name="status" value="{{ request('status') }}">
        <div class="relative flex-1 min-w-[240px]">
            <svg class="absolute left-3 top-1/2 -translate-y-1/2 h-4 w-4" style="color: #AEB7D1;" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M9 3.5a5.5 5.5 0 100 11 5.5 5.5 0 000-11zM2 9a7 7 0 1112.452 4.391l3.328 3.329a.75.75 0 11-1.06 1.06l-3.329-3.328A7 7 0 012 9z" clip-rule="evenodd" /></svg>
            <input type="search" name="q" value="{{ request('q') }}" placeholder="Search by customer, phone or destination…"
                   aria-label="Search trips by customer, phone or destination"
                   class="w-full rounded-lg pl-9 text-sm py-2.5 shadow-none" style="border: 1.5px solid #E7EAF0;">
        </div>
        @if (request()->anyFilled(['q', 'readiness']))
            <a href="{{ request()->fullUrlWithQuery(['q' => null, 'readiness' => null]) }}" class="text-xs font-medium" style="color: #718096;">Clear</a>
        @endif
        <span class="ml-auto text-xs shrink-0" style="color: #718096;">{{ number_format($trips->total()) }} {{ Str::plural('result', $trips->total()) }}</span>
    </form>

    @if ($trips->isEmpty())
        <div class="rounded-2xl bg-white px-6 py-14 text-center" style="border: 1px dashed #E7EAF0;">
            <svg class="mx-auto h-11 w-11" style="color: #D7B98E;" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.4"><path stroke-linecap="round" stroke-linejoin="round" d="M8.161 2.58a1.5 1.5 0 011.678 0l4.144 2.796 4.144-2.796a1.5 1.5 0 012.373 1.229v13.564a1.5 1.5 0 01-.878 1.363l-5.639 2.579a1.5 1.5 0 01-1.259 0L8.5 18.084l-4.144 2.796A1.5 1.5 0 012 19.65V6.087a1.5 1.5 0 01.878-1.363l5.283-2.144z" /></svg>
            <h3 class="mt-4 text-base font-semibold" style="color: #172342;">
                @if (request()->anyFilled(['q', 'status', 'readiness']))
                    No trips match this view
                @else
                    No trips yet
                @endif
            </h3>
            <p class="mt-1.5 text-sm max-w-sm mx-auto" style="color: #718096;">
                @if (request()->anyFilled(['q', 'status', 'readiness']))
                    Try a different search, stage or readiness filter.
                @else
                    Create a trip to start planning a customer's journey.
                @endif
            </p>
            @unless (request()->anyFilled(['q', 'status', 'readiness']))
                <a href="{{ route('trips.create') }}" class="mt-5 inline-flex items-center gap-1.5 rounded-lg px-4 py-2.5 text-sm font-semibold" style="background: #172342; color: #fff;">
                    + Create trip
                </a>
            @endunless
        </div>
    @else
        {{-- Desktop: premium trip directory --}}
        <div class="hidden lg:block rounded-2xl bg-white overflow-hidden" style="border: 1px solid #E7EAF0;">
            <table class="w-full text-sm">
                <thead>
                    <tr class="text-left text-[11px] font-semibold uppercase tracking-wide" style="color: #4A5568; border-bottom: 1px solid #E7EAF0;">
                        <th class="py-3 pl-5 pr-3 font-semibold">Traveller</th>
                        <th class="py-3 px-3 font-semibold">Journey</th>
                        <th class="py-3 px-3 font-semibold">Travel dates</th>
                        <th class="py-3 px-3 font-semibold">Status</th>
                        <th class="py-3 px-3 font-semibold">Itinerary</th>
                        <th class="py-3 pl-3 pr-5 font-semibold text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y" style="border-color: #E7EAF0;">
                    @foreach ($trips as $trip)
                        <tr class="transition-colors hover:bg-[#F8F7F3]">
                            <td class="py-3.5 pl-5 pr-3">
                                <div class="flex items-center gap-3">
                                    <x-avatar :name="$trip->customer->name" />
                                    <div class="min-w-0">
                                        <p class="text-sm font-semibold truncate" style="color: #172342;">{{ $trip->customer->name }}</p>
                                        @if ($trip->travellers_count)
                                            <p class="text-xs truncate mt-0.5" style="color: #718096;">{{ $trip->travellers_count }} {{ Str::plural('traveller', $trip->travellers_count) }}</p>
                                        @endif
                                    </div>
                                </div>
                            </td>
                            <td class="py-3.5 px-3 align-middle">
                                <p class="text-xs font-medium truncate max-w-[200px]" style="color: #172342;">{{ $trip->destination }}</p>
                            </td>
                            <td class="py-3.5 px-3 align-middle whitespace-nowrap">
                                @if ($trip->start_date)
                                    <p class="text-xs" style="color: #172342;">{{ $trip->start_date->format('d M Y') }}@if ($trip->end_date) &ndash; {{ $trip->end_date->format('d M Y') }} @endif</p>
                                    @if ($trip->end_date)
                                        <p class="text-[11px] mt-0.5" style="color: #718096;">{{ $trip->start_date->diffInDays($trip->end_date) }} {{ Str::plural('day', $trip->start_date->diffInDays($trip->end_date)) }}</p>
                                    @endif
                                @else
                                    <span class="text-xs italic" style="color: #AEB7D1;">Dates not set</span>
                                @endif
                            </td>
                            <td class="py-3.5 px-3 align-middle">
                                <x-status-badge :color="$trip->status->badgeColor()" :label="$trip->status->label()" />
                            </td>
                            <td class="py-3.5 px-3 align-middle">
                                @if ($trip->itinerary)
                                    <span class="inline-flex items-center gap-1 text-xs font-medium" style="color: #159B72;">Ready</span>
                                @elseif ($trip->status === \App\Enums\TripStatus::Ready)
                                    <span class="inline-flex items-center gap-1 text-xs font-medium" style="color: #D98262;">Missing</span>
                                @else
                                    <span class="text-xs" style="color: #AEB7D1;">—</span>
                                @endif
                            </td>
                            <td class="py-3.5 pl-3 pr-5 text-right whitespace-nowrap align-middle">
                                <a href="{{ route('trips.show', $trip) }}" class="inline-flex items-center rounded-md px-2.5 py-1.5 text-xs font-semibold" style="background: rgba(23,35,66,.06); color: #172342;">View journey</a>
                                @can('update', $trip)
                                    <a href="{{ route('trips.edit', $trip) }}" class="ml-2 text-xs font-medium" style="color: #718096;">Edit</a>
                                @endcan
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        {{-- Mobile: premium trip cards --}}
        <div class="lg:hidden space-y-3">
            @foreach ($trips as $trip)
                <div class="rounded-2xl bg-white overflow-hidden" style="border: 1px solid #E7EAF0;">
                    <div class="flex items-start gap-3 p-4">
                        <x-avatar :name="$trip->customer->name" />
                        <div class="min-w-0 flex-1">
                            <div class="flex items-center justify-between gap-2">
                                <p class="text-sm font-semibold truncate" style="color: #172342;">{{ $trip->customer->name }}</p>
                                <x-status-badge :color="$trip->status->badgeColor()" :label="$trip->status->label()" />
                            </div>
                            @if ($trip->travellers_count)
                                <p class="text-xs mt-0.5" style="color: #718096;">{{ $trip->travellers_count }} {{ Str::plural('traveller', $trip->travellers_count) }}</p>
                            @endif
                        </div>
                    </div>

                    <div class="mx-4 mb-3 rounded-xl px-3.5 py-3" style="background: #F8F7F3;">
                        <p class="text-sm font-semibold" style="color: #172342;">{{ $trip->destination }}</p>
                        <p class="text-xs mt-0.5" style="color: #718096;">
                            @if ($trip->start_date)
                                {{ $trip->start_date->format('d M Y') }}@if ($trip->end_date) &ndash; {{ $trip->end_date->format('d M Y') }} @endif
                            @else
                                Dates not set
                            @endif
                        </p>
                    </div>

                    <div class="flex items-center justify-between px-4 pb-3 text-xs" style="color: #718096;">
                        <span>
                            @if ($trip->itinerary)
                                <span style="color: #159B72;">Itinerary ready</span>
                            @elseif ($trip->status === \App\Enums\TripStatus::Ready)
                                <span style="color: #D98262;">Itinerary missing</span>
                            @else
                                No itinerary yet
                            @endif
                        </span>
                    </div>

                    <div class="flex items-center gap-2 p-3" style="border-top: 1px solid #E7EAF0;">
                        <a href="{{ route('trips.show', $trip) }}"
                           class="flex-1 inline-flex items-center justify-center rounded-lg text-sm font-semibold py-2.5"
                           style="background: #172342; color: #fff;">
                            View journey
                        </a>
                        @can('update', $trip)
                            <a href="{{ route('trips.edit', $trip) }}"
                               class="inline-flex items-center justify-center rounded-lg px-4 py-2.5 text-sm font-medium"
                               style="border: 1px solid #E7EAF0; color: #718096;">
                                Edit
                            </a>
                        @endcan
                    </div>
                </div>
            @endforeach
        </div>

        <div class="mt-5">{{ $trips->links() }}</div>
    @endif
@endsection
