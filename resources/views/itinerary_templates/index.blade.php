@extends('layouts.app')

@section('title', 'Itinerary templates')

@section('content')
    {{-- Workspace header — Meridian navy, matches Customers/Enquiries/Trips/Bookings --}}
    <div class="relative overflow-hidden rounded-2xl mb-6" style="background: linear-gradient(135deg, #172342 0%, #101A33 100%); box-shadow: 0 10px 24px -14px rgba(16,26,51,.5);">
        <div class="absolute -top-20 -right-16 h-64 w-64 rounded-full opacity-[0.14] blur-3xl" style="background: radial-gradient(circle, #D7B98E, transparent 70%);"></div>

        <div class="relative flex flex-wrap items-center justify-between gap-5 px-6 py-6 sm:px-8">
            <div class="max-w-xl">
                <p class="flex items-center gap-2 text-[11px] font-semibold uppercase tracking-[0.2em] mb-2" style="color: #D7B98E;">
                    <span class="h-px w-6" style="background: #D7B98E;"></span>
                    Reusable Day Plans
                </p>
                <h1 class="text-[26px] sm:text-[28px] font-semibold tracking-tight text-white">Itinerary templates</h1>
                <p class="mt-1.5 text-sm" style="color: #C7CEE3;">Destination-specific day-by-day plans your team can generate a trip itinerary from in seconds.</p>
            </div>
            <a href="{{ route('itinerary-templates.create') }}"
               class="shrink-0 inline-flex items-center gap-1.5 rounded-lg px-4 py-2.5 text-sm font-semibold transition-transform hover:-translate-y-px"
               style="background: #D7B98E; color: #172342;">
                <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor"><path d="M10 3a1 1 0 011 1v5h5a1 1 0 110 2h-5v5a1 1 0 11-2 0v-5H4a1 1 0 110-2h5V4a1 1 0 011-1z" /></svg>
                New template
            </a>
        </div>
    </div>

    {{-- Overview metrics — real data only --}}
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-3.5 mb-6">
        <div class="rounded-xl bg-white p-4" style="border: 1px solid #E7EAF0;">
            <div class="flex items-center justify-between">
                <p class="text-[12.5px] font-medium" style="color: #718096;">Total templates</p>
                <span class="flex h-8 w-8 items-center justify-center rounded-lg" style="background: rgba(23,35,66,.07); color: #172342;">
                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="currentColor"><path fill-rule="evenodd" d="M5.625 1.5c-1.036 0-1.875.84-1.875 1.875v17.25c0 1.035.84 1.875 1.875 1.875h12.75c1.035 0 1.875-.84 1.875-1.875V12.75A3.75 3.75 0 0016.5 9h-1.875a1.875 1.875 0 01-1.875-1.875V5.25A3.75 3.75 0 009 1.5H5.625z" clip-rule="evenodd" /></svg>
                </span>
            </div>
            <p class="mt-2.5 text-[26px] leading-none font-semibold tabular-nums" style="color: #172342;">{{ number_format($totalTemplates) }}</p>
            <p class="mt-1.5 text-xs" style="color: #9b8f78;">All destinations</p>
        </div>

        <a href="{{ route('itinerary-templates.index', ['status' => 'active']) }}" class="block rounded-xl bg-white p-4 transition-shadow hover:shadow-md" style="border: 1px solid #E7EAF0;">
            <div class="flex items-center justify-between">
                <p class="text-[12.5px] font-medium" style="color: #718096;">Active</p>
                <span class="flex h-8 w-8 items-center justify-center rounded-lg" style="background: rgba(21,155,114,.1); color: #159B72;">
                    <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M16.704 4.153a.75.75 0 01.143 1.052l-8 10.5a.75.75 0 01-1.127.075l-4.5-4.5a.75.75 0 011.06-1.06l3.894 3.893 7.48-9.817a.75.75 0 011.05-.143z" clip-rule="evenodd" /></svg>
                </span>
            </div>
            <p class="mt-2.5 text-[26px] leading-none font-semibold tabular-nums" style="color: #172342;">{{ number_format($activeCount) }}</p>
            <p class="mt-1.5 text-xs" style="color: #9b8f78;">Available to generate</p>
        </a>

        <div class="rounded-xl bg-white p-4" style="border: 1px solid #E7EAF0;">
            <div class="flex items-center justify-between">
                <p class="text-[12.5px] font-medium" style="color: #718096;">Destinations covered</p>
                <span class="flex h-8 w-8 items-center justify-center rounded-lg" style="background: rgba(215,185,142,.18); color: #B9693F;">
                    <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M9.69 18.933l.003.001C9.89 19.02 10 19 10 19s.11.02.308-.066l.002-.001.006-.003.018-.008a5.741 5.741 0 00.281-.14c.186-.096.446-.24.757-.433.62-.384 1.445-.966 2.274-1.765C15.302 14.988 17 12.493 17 9A7 7 0 103 9c0 3.492 1.698 5.988 3.355 7.584a13.731 13.731 0 002.273 1.765 11.842 11.842 0 00.976.544l.062.029.018.008.006.003zM10 11.25a2.25 2.25 0 100-4.5 2.25 2.25 0 000 4.5z" clip-rule="evenodd" /></svg>
                </span>
            </div>
            <p class="mt-2.5 text-[26px] leading-none font-semibold tabular-nums" style="color: #172342;">{{ number_format($destinationCount) }}</p>
            <p class="mt-1.5 text-xs" style="color: #9b8f78;">Unique destinations</p>
        </div>

        <div class="rounded-xl bg-white p-4" style="border: 1px solid #E7EAF0;">
            <div class="flex items-center justify-between">
                <p class="text-[12.5px] font-medium" style="color: #718096;">Average length</p>
                <span class="flex h-8 w-8 items-center justify-center rounded-lg" style="background: rgba(23,35,66,.07); color: #172342;">
                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="currentColor"><path fill-rule="evenodd" d="M12 2.25a9.75 9.75 0 100 19.5 9.75 9.75 0 000-19.5zM12.75 7.5a.75.75 0 00-1.5 0v5c0 .27.144.518.378.651l3.5 2a.75.75 0 00.744-1.302l-3.122-1.784V7.5z" clip-rule="evenodd" /></svg>
                </span>
            </div>
            <p class="mt-2.5 text-[26px] leading-none font-semibold tabular-nums" style="color: #172342;">{{ $avgDays }}</p>
            <p class="mt-1.5 text-xs" style="color: #9b8f78;">{{ Str::plural('day', $avgDays) }} per template</p>
        </div>
    </div>

    {{-- Search + status filter --}}
    <form method="GET" class="mb-5 flex flex-wrap items-center gap-2.5 rounded-xl bg-white px-4 py-3" style="border: 1px solid #E7EAF0;">
        <div class="relative flex-1 min-w-[240px]">
            <svg class="absolute left-3 top-1/2 -translate-y-1/2 h-4 w-4" style="color: #AEB7D1;" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M9 3.5a5.5 5.5 0 100 11 5.5 5.5 0 000-11zM2 9a7 7 0 1112.452 4.391l3.328 3.329a.75.75 0 11-1.06 1.06l-3.329-3.328A7 7 0 012 9z" clip-rule="evenodd" /></svg>
            <input type="search" name="q" value="{{ request('q') }}" placeholder="Search templates by name or destination…"
                   aria-label="Search templates by name or destination"
                   class="w-full rounded-lg pl-9 text-sm py-2.5 shadow-none" style="border: 1.5px solid #E7EAF0;">
        </div>
        <select name="status" onchange="this.form.submit()" aria-label="Filter by status" class="rounded-lg text-sm py-2.5 shadow-none" style="border: 1.5px solid #E7EAF0;">
            <option value="">All templates</option>
            <option value="active" @selected(request('status') === 'active')>Active only</option>
            <option value="inactive" @selected(request('status') === 'inactive')>Inactive only</option>
        </select>
        @if (request()->anyFilled(['q', 'status']))
            <a href="{{ route('itinerary-templates.index') }}" class="text-xs font-medium" style="color: #718096;">Clear</a>
        @endif
        <span class="ml-auto text-xs shrink-0" style="color: #718096;">{{ number_format($templates->total()) }} {{ Str::plural('result', $templates->total()) }}</span>
    </form>

    @if ($templates->isEmpty())
        <div class="rounded-2xl bg-white px-6 py-14 text-center" style="border: 1px dashed #E7EAF0;">
            <svg class="mx-auto h-11 w-11" style="color: #D7B98E;" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.4"><path stroke-linecap="round" stroke-linejoin="round" d="M5.625 1.5c-1.036 0-1.875.84-1.875 1.875v17.25c0 1.035.84 1.875 1.875 1.875h12.75c1.035 0 1.875-.84 1.875-1.875V12.75A3.75 3.75 0 0016.5 9h-1.875a1.875 1.875 0 01-1.875-1.875V5.25A3.75 3.75 0 009 1.5H5.625z" /></svg>
            <h3 class="mt-4 text-base font-semibold" style="color: #172342;">
                {{ request()->anyFilled(['q', 'status']) ? 'No templates match this view' : 'No itinerary templates yet' }}
            </h3>
            <p class="mt-1.5 text-sm max-w-sm mx-auto" style="color: #718096;">
                @if (request()->anyFilled(['q', 'status']))
                    Try a different search or filter.
                @else
                    Create reusable day-by-day plans per destination so staff can generate trip itineraries in seconds.
                @endif
            </p>
            @unless (request()->anyFilled(['q', 'status']))
                <a href="{{ route('itinerary-templates.create') }}" class="mt-5 inline-flex items-center gap-1.5 rounded-lg px-4 py-2.5 text-sm font-semibold" style="background: #172342; color: #fff;">
                    + New template
                </a>
            @endunless
        </div>
    @else
        <div class="rounded-2xl bg-white overflow-hidden" style="border: 1px solid #E7EAF0;">
            @foreach ($templates as $template)
                <div class="flex flex-wrap items-center gap-3 px-5 py-4" style="{{ ! $loop->first ? 'border-top: 1px solid #E7EAF0;' : '' }}">
                    <div class="flex-1 min-w-0">
                        <a href="{{ route('itinerary-templates.show', $template) }}" class="text-sm font-semibold hover:underline" style="color: #172342;">{{ $template->name }}</a>
                        <p class="text-xs mt-0.5" style="color: #718096;">{{ $template->destination }} &middot; {{ $template->days_count }} {{ Str::plural('day', $template->days_count) }}</p>
                    </div>
                    <span class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-[11px] font-medium" style="background: {{ $template->is_active ? 'rgba(21,155,114,.1)' : 'rgba(174,183,209,.15)' }}; color: {{ $template->is_active ? '#159B72' : '#718096' }};">
                        <span class="h-1.5 w-1.5 rounded-full" style="background: {{ $template->is_active ? '#159B72' : '#AEB7D1' }};"></span>
                        {{ $template->is_active ? 'Active' : 'Inactive' }}
                    </span>
                    <div class="flex items-center gap-3 shrink-0">
                        <a href="{{ route('itinerary-templates.show', $template) }}" class="text-xs font-semibold rounded-md px-2.5 py-1.5" style="background: rgba(23,35,66,.06); color: #172342;">View</a>
                        <a href="{{ route('itinerary-templates.edit', $template) }}" class="text-xs font-medium" style="color: #718096;">Edit</a>
                        <form method="POST" action="{{ route('itinerary-templates.toggle-active', $template) }}">
                            @csrf
                            @method('PATCH')
                            <button type="submit" class="text-xs font-medium" style="color: #718096;">
                                {{ $template->is_active ? 'Deactivate' : 'Activate' }}
                            </button>
                        </form>
                        <form method="POST" action="{{ route('itinerary-templates.destroy', $template) }}" onsubmit="return confirm('Delete this template? Trips already generated from it are not affected.');">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="text-xs font-medium" style="color: #D98262;">Delete</button>
                        </form>
                    </div>
                </div>
            @endforeach
        </div>

        <div class="mt-5">{{ $templates->links() }}</div>
    @endif
@endsection
