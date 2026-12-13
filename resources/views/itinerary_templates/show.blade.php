@extends('layouts.app')

@section('title', $template->name)

@section('content')
@php
    $length = $template->days->count();
    $activities = $template->days->sum(fn ($day) => $day->items->count());
    $empty = $template->days->filter(fn ($day) => $day->items->isEmpty() && ! $day->notes)->count();
@endphp

<div class="dash bk">
    <header class="bk-hero">
        <div class="bk-hero-main">
            <div class="bk-dates">
                <div><span class="dep-day">{{ $length }}</span><span class="dep-month">{{ Str::plural('day', $length) }}</span></div>
            </div>
            <div class="bk-hero-title">
                <div class="bk-badges">
                    <span class="dep-countdown">Itinerary template</span>
                    <span class="dep-countdown {{ $template->is_active ? 'is-live' : 'is-near' }}">{{ $template->is_active ? 'Active' : 'Inactive' }}</span>
                </div>
                <h2>{{ $template->name }}</h2>
                <p>{{ $template->destination }}</p>
                <p class="bk-hero-meta">{{ $activities }} {{ Str::plural('activity', $activities) }} &middot; Last changed {{ $template->updated_at->format('j M Y') }}</p>
            </div>
        </div>
        <div class="bk-actions">
            <a href="{{ route('itinerary-templates.index') }}" class="bk-hero-btn">All templates</a>
            @can('update', $template)
                <a href="{{ route('itinerary-templates.edit', $template) }}" class="bk-hero-btn is-main">Edit</a>
                <form method="POST" action="{{ route('itinerary-templates.toggle-active', $template) }}">
                    @csrf @method('PATCH')
                    <button type="submit" class="bk-hero-btn">{{ $template->is_active ? 'Deactivate' : 'Activate' }}</button>
                </form>
            @endcan
            @can('delete', $template)
                <form method="POST" action="{{ route('itinerary-templates.destroy', $template) }}" onsubmit="return confirm('Delete this template? Trips already generated from it are not affected.');">
                    @csrf @method('DELETE')
                    <button type="submit" class="bk-hero-btn is-danger">Delete</button>
                </form>
            @endcan
        </div>
    </header>

    @unless ($template->is_active)
        <p class="cust-note">This template is not offered when you plan a trip. Activate it to use it again.</p>
    @endunless

    <section class="dash-panel is-invoices" aria-labelledby="plan-title">
        <x-dash.panel-head id="plan-title" icon="checklist" title="Day by day" :sub="$empty ? $empty.' '.Str::plural('day', $empty).' still empty' : null" />
        @if ($template->description) <p class="it-intro">{{ $template->description }}</p> @endif
        @forelse ($template->days as $day)
            <article class="it-day">
                <div class="it-date"><b>Day {{ $day->day_number }}</b></div>
                <div class="it-body">
                    @if ($day->notes) <p class="it-notes">{{ $day->notes }}</p> @endif
                    @if ($day->items->isEmpty())
                        @unless ($day->notes) <p class="desk-context">Nothing planned for this day.</p> @endunless
                    @else
                        <ul>
                            @foreach ($day->items as $item)
                                <li class="it-item">
                                    <span class="it-time">{{ $item->time ? \Illuminate\Support\Carbon::parse($item->time)->format('g:i A') : '' }}</span>
                                    <div class="bk-pay-main">
                                        <span class="it-title">{{ $item->title }}</span>
                                        @if ($item->notes) <span class="desk-context">{{ $item->notes }}</span> @endif
                                    </div>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </div>
            </article>
        @empty
            <p class="dash-none">No days added yet. Use Edit to write the plan.</p>
        @endforelse
    </section>
</div>
@endsection
