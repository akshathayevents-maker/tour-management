{{-- The day plan. Expects $trip with itinerary.days.items loaded. --}}
@php
    $itinerary = $trip->itinerary;
    $days = $itinerary?->days ?? collect();
    $activityCount = $days->sum(fn ($day) => $day->items->count());
    $placeCount = $days->pluck('destination')->filter()->unique()->count();
    $nextDay = ($days->max('day_number') ?? 0) + 1;
    $place = null;
@endphp

<section class="dash-panel is-bookings" id="itinerary" aria-labelledby="itinerary-title">
    <x-dash.panel-head id="itinerary-title" icon="calendar" title="Day plan"
        :sub="$days->isEmpty() ? null : collect([
            $days->count().' '.Str::plural('day', $days->count()),
            $placeCount > 1 ? $placeCount.' places' : null,
            $activityCount.' '.Str::plural('activity', $activityCount),
        ])->filter()->join(', ')">
        @if ($days->isNotEmpty()) <a href="{{ route('trips.itinerary-builder.create', $trip) }}" class="dash-link">Use a template</a> @endif
    </x-dash.panel-head>

    @if ($itinerary?->notes) <p class="it-intro">{{ $itinerary->notes }}</p> @endif

    @if ($days->isEmpty())
        <div class="dash-none">
            <p>No day plan yet. Start from a saved template, or write it day by day.</p>
            <div class="cust-links cust-gap">
                <a href="{{ route('trips.itinerary-builder.create', $trip) }}" class="bk-btn is-small is-main">Use a template</a>
                <form method="POST" action="{{ $itinerary ? route('itinerary-days.store', $itinerary) : route('trips.itinerary.store', $trip) }}">
                    @csrf
                    @if ($itinerary) <input type="hidden" name="day_number" value="1"> @endif
                    <button type="submit" class="bk-btn is-small">{{ $itinerary ? '+ Add day 1' : 'Start with an empty plan' }}</button>
                </form>
            </div>
        </div>
    @else
        @foreach ($days as $day)
            @if ($day->destination && $day->destination !== $place)
                <h4 class="it-place">{{ $place = $day->destination }}</h4>
            @endif
            @include('itineraries._day')
        @endforeach
        <form method="POST" action="{{ route('itinerary-days.store', $itinerary) }}" class="bk-foot">
            @csrf
            <input type="hidden" name="day_number" value="{{ $nextDay }}">
            <button type="submit" class="bk-btn is-small">+ Add day {{ $nextDay }}</button>
        </form>
    @endif
</section>
