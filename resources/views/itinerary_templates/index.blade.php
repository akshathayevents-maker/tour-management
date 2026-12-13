@extends('layouts.app')

@section('title', 'Itinerary templates')

@section('content')
@php
    $keys = ['q', 'status', 'destination'];
    $link = fn (array $query) => route('itinerary-templates.index', array_filter([...request()->only($keys), ...$query]));
    $filtered = request()->anyFilled($keys);
    $daysShown = 4;
@endphp

<div class="dash bk">
    <x-ix.head title="Itinerary templates">
        @if ($totalTemplates === 0)
            Plan a destination once, then reuse it for every trip.
        @else
            <strong>{{ number_format($activeCount) }}</strong> ready to use, covering
            <strong>{{ number_format($destinationCount) }}</strong> {{ Str::plural('destination', $destinationCount) }}.
        @endif
        <x-slot:actions>
            @can('create', \App\Models\ItineraryTemplate::class)
                <a href="{{ route('itinerary-templates.create') }}" class="bk-hero-btn is-main">New template</a>
            @endcan
        </x-slot:actions>
    </x-ix.head>

    @if ($totalTemplates > 0)
        <nav class="ix-stages" aria-label="Filter by status">
            <x-ix.stage label="All" :count="$totalTemplates" hue="navy" :href="$link(['status' => null])" :active="! request()->filled('status')" />
            <x-ix.stage label="Active" :count="$activeCount" hue="green" :href="$link(['status' => 'active'])" :active="request('status') === 'active'" />
            <x-ix.stage label="Inactive" :count="$totalTemplates - $activeCount" hue="slate" :href="$link(['status' => 'inactive'])" :active="request('status') === 'inactive'" />
        </nav>
    @endif

    <section class="dash-panel is-invoices" aria-labelledby="template-list">
        <x-dash.panel-head id="template-list" icon="checklist" title="{{ $filtered ? 'Matching templates' : 'All templates' }}"
            :sub="$templates->total() > 0 ? 'Showing '.$templates->firstItem().' to '.$templates->lastItem().' of '.number_format($templates->total()).', by destination' : null" />

        @if ($totalTemplates > 0)
            <x-ix.tools :action="route('itinerary-templates.index')" placeholder="Template name or destination" :keep="['status']" :filters="['destination']">
                <label class="bk-label">Destination
                    <select name="destination" class="bk-input" onchange="this.form.submit()">
                        <option value="">All destinations</option>
                        @foreach ($destinations as $destination => $count)
                            <option value="{{ $destination }}" @selected(request('destination') === (string) $destination)>{{ $destination }} ({{ $count }})</option>
                        @endforeach
                    </select>
                </label>
            </x-ix.tools>
        @endif

        @if ($templates->isEmpty())
            <x-ix.empty :filtered="$filtered" :clear="route('itinerary-templates.index')" title="No templates yet">
                <p>Write a day-by-day plan for a place you sell often. Your team can copy it into any trip.</p>
                @can('create', \App\Models\ItineraryTemplate::class)
                    <a href="{{ route('itinerary-templates.create') }}" class="bk-btn is-main">Create your first template</a>
                @endcan
            </x-ix.empty>
        @else
            <div class="ix-grid">
                @foreach ($templates as $template)
                    @php $length = $template->durationInDays(); @endphp
                    <article class="dep-card {{ $template->is_active ? '' : 'is-past' }}">
                        <div class="dep-top">
                            <span class="dep-date">
                                <span class="dep-day">{{ $length }}</span>
                                <span class="dep-month">{{ Str::plural('day', $length) }}</span>
                            </span>
                            <span class="dep-trip">
                                <a href="{{ route('itinerary-templates.show', $template) }}" class="dep-destination ix-link">{{ $template->name }}</a>
                                <span class="dep-who">{{ $template->destination }}</span>
                            </span>
                            <span class="dep-countdown {{ $template->is_active ? 'is-live' : '' }}">{{ $template->is_active ? 'Active' : 'Inactive' }}</span>
                        </div>
                        <div class="tpl-days">
                            @if ($length === 0)
                                <p class="desk-hint">No days planned yet.</p>
                            @else
                                <ol>
                                    @foreach ($template->days->take($daysShown) as $day)
                                        <li>
                                            <b>Day {{ $day->day_number }}</b>
                                            <span>
                                                {{ $day->items->first()?->title ?? ($day->notes ? Str::limit($day->notes, 60) : 'Free day') }}
                                                @if ($day->items->count() > 1) <span class="desk-hint">and {{ $day->items->count() - 1 }} more</span> @endif
                                            </span>
                                        </li>
                                    @endforeach
                                </ol>
                                @if ($length > $daysShown)
                                    <p class="tpl-rest">{{ $length - $daysShown }} more {{ Str::plural('day', $length - $daysShown) }} in the full plan</p>
                                @endif
                            @endif
                        </div>
                        <div class="dep-foot">
                            <div class="ix-acts ix-above">
                                @can('update', $template)
                                    <a href="{{ route('itinerary-templates.edit', $template) }}" class="bk-btn is-small" aria-label="Edit {{ $template->name }}">Edit</a>
                                    <form method="POST" action="{{ route('itinerary-templates.toggle-active', $template) }}">
                                        @csrf @method('PATCH')
                                        <button class="bk-btn is-small">{{ $template->is_active ? 'Deactivate' : 'Activate' }}</button>
                                    </form>
                                @endcan
                                @can('delete', $template)
                                    <form method="POST" action="{{ route('itinerary-templates.destroy', $template) }}" onsubmit="return confirm('Delete this template? Trips already generated from it are not affected.');">
                                        @csrf @method('DELETE')
                                        <button class="bk-btn is-small is-danger">Delete</button>
                                    </form>
                                @endcan
                            </div>
                        </div>
                    </article>
                @endforeach
            </div>
            @if ($templates->hasPages()) <div class="ix-pages">{{ $templates->links() }}</div> @endif
        @endif
    </section>
</div>
@endsection
