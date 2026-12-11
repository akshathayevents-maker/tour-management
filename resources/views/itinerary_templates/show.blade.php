@extends('layouts.app')

@section('title', $template->name)

@section('content')
    <a href="{{ route('itinerary-templates.index') }}" class="inline-flex items-center gap-1.5 text-xs mb-3" style="color: #718096;">
        <svg class="h-3 w-3" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M12.79 5.23a.75.75 0 01-.02 1.06L8.832 10l3.938 3.71a.75.75 0 11-1.04 1.08l-4.5-4.25a.75.75 0 010-1.08l4.5-4.25a.75.75 0 011.06.02z" clip-rule="evenodd" /></svg>
        Itinerary templates
    </a>

    {{-- Dossier header --}}
    <div class="relative overflow-hidden rounded-2xl mb-6" style="background: linear-gradient(135deg, #172342 0%, #101A33 100%); box-shadow: 0 10px 24px -14px rgba(16,26,51,.5);">
        <div class="relative flex flex-wrap items-start justify-between gap-4 px-6 py-6 sm:px-8">
            <div>
                <div class="flex items-center gap-2 mb-2">
                    <span class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-[11px] font-medium" style="background: {{ $template->is_active ? 'rgba(21,155,114,.18)' : 'rgba(255,255,255,.1)' }}; color: {{ $template->is_active ? '#6FE0B8' : '#C7CEE3' }};">
                        <span class="h-1.5 w-1.5 rounded-full" style="background: {{ $template->is_active ? '#159B72' : '#AEB7D1' }};"></span>
                        {{ $template->is_active ? 'Active' : 'Inactive' }}
                    </span>
                </div>
                <h1 class="text-[26px] sm:text-[28px] font-semibold tracking-tight text-white">{{ $template->name }}</h1>
                <p class="mt-1.5 text-sm" style="color: #C7CEE3;">{{ $template->destination }} &middot; {{ $template->days->count() }} {{ Str::plural('day', $template->days->count()) }}</p>
            </div>
            <div class="flex items-center gap-2">
                <a href="{{ route('itinerary-templates.edit', $template) }}"
                   class="inline-flex items-center rounded-lg px-3.5 py-2 text-xs font-semibold"
                   style="background: rgba(255,255,255,.1); border: 1px solid rgba(255,255,255,.15); color: #fff;">
                    Edit template
                </a>
                <form method="POST" action="{{ route('itinerary-templates.toggle-active', $template) }}">
                    @csrf
                    @method('PATCH')
                    <button type="submit"
                            class="inline-flex items-center rounded-lg px-3.5 py-2 text-xs font-semibold"
                            style="background: rgba(255,255,255,.1); border: 1px solid rgba(255,255,255,.15); color: #fff;">
                        {{ $template->is_active ? 'Deactivate' : 'Activate' }}
                    </button>
                </form>
            </div>
        </div>
    </div>

    @if ($template->description)
        <div class="rounded-2xl bg-white p-5 mb-6" style="border: 1px solid #E7EAF0;">
            <p class="text-[11px] font-semibold uppercase tracking-wide mb-2" style="color: #4A5568;">Overview</p>
            <p class="text-sm leading-relaxed" style="color: #172342;">{{ $template->description }}</p>
        </div>
    @endif

    {{-- Day-by-day itinerary --}}
    @if ($template->days->isEmpty())
        <div class="rounded-2xl bg-white px-6 py-14 text-center" style="border: 1px dashed #E7EAF0;">
            <p class="text-sm font-semibold" style="color: #172342;">No days added yet</p>
            <p class="mt-1.5 text-sm" style="color: #718096;">Edit this template to add a day-by-day plan.</p>
        </div>
    @else
        <div class="space-y-4">
            @foreach ($template->days as $day)
                <div class="rounded-2xl bg-white overflow-hidden" style="border: 1px solid #E7EAF0;">
                    <div class="flex items-center gap-3 px-5 py-3.5" style="background: #F8F7F3; border-bottom: 1px solid #E7EAF0;">
                        <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg text-xs font-bold" style="background: #172342; color: #D7B98E;">
                            {{ $day->day_number }}
                        </span>
                        <p class="text-sm font-semibold" style="color: #172342;">Day {{ $day->day_number }}</p>
                        @if ($day->notes)
                            <span class="text-xs" style="color: #718096;">&middot; {{ $day->notes }}</span>
                        @endif
                    </div>

                    @if ($day->items->isEmpty())
                        <p class="px-5 py-4 text-sm italic" style="color: #AEB7D1;">No activities added for this day.</p>
                    @else
                        <div class="divide-y" style="border-color: #E7EAF0;">
                            @foreach ($day->items as $item)
                                <div class="flex items-start gap-3 px-5 py-3">
                                    <span class="shrink-0 text-xs font-semibold tabular-nums mt-0.5 w-14" style="color: #B9693F;">{{ $item->time ?? '—' }}</span>
                                    <div class="min-w-0 flex-1">
                                        <p class="text-sm font-medium" style="color: #172342;">{{ $item->title }}</p>
                                        @if ($item->notes)
                                            <p class="text-xs mt-0.5" style="color: #718096;">{{ $item->notes }}</p>
                                        @endif
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    @endif
                </div>
            @endforeach
        </div>
    @endif
@endsection
