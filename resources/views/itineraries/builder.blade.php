@extends('layouts.app')

@section('title', 'Build itinerary')

@section('content')
@php
    $existingDays = $trip->itinerary?->days ?? collect();
    $activities = $existingDays->sum(fn ($day) => $day->items->count());
    $tripDays = $trip->start_date && $trip->end_date ? (int) $trip->start_date->diffInDays($trip->end_date) + 1 : null;
    // After a failed save, show what was typed. Otherwise start from the trip itself.
    $segments = session()->hasOldInput() ? (array) old('segments', []) : [];
    $segments = $segments ?: [['destination' => Str::limit($trip->destination, 255, ''), 'days' => min(60, $tripDays ?? 1)]];
@endphp

    <x-fm.form title="Build itinerary" :action="route('trips.itinerary-builder.store', $trip)" :back="route('trips.show', $trip)" back-label="Back to trip"
        :submit="$existingDays->isEmpty() ? 'Build itinerary' : 'Replace itinerary'" saving="Building…" :summary="['build_stops' => 'Places', 'build_days' => 'Length']">
        <x-slot:intro>For the trip to {{ $trip->destination }}. Add each place in travel order. You can change every day afterwards.</x-slot:intro>

        <div data-bld @if ($tripDays) data-trip-days="{{ $tripDays }}" @endif>
            <x-fm.panel tone="is-opportunities" icon="departures" title="Places, in travel order"
                :sub="$tripDays ? 'The trip is '.$tripDays.' '.Str::plural('day', $tripDays).', '.$trip->start_date->format('j M').' to '.$trip->end_date->format('j M Y') : 'This trip has no dates yet'">
                <x-fm.error name="segments" />
                <div data-bld-stops>
                    @foreach ($segments as $s => $segment)
                        @include('itineraries._builder_stop', ['segment' => (array) $segment, 'number' => $loop->iteration])
                    @endforeach
                </div>
                <button type="button" class="bk-btn tpl-add" data-bld-add>+ Add place</button>
                <p class="fm-warn" data-bld-total role="status" hidden></p>
                <template data-bld-blank>@include('itineraries._builder_stop', ['s' => 999, 'segment' => ['days' => 1], 'number' => 1])</template>
                @if ($templates->isEmpty())
                    <p class="fm-note">You have no templates yet, so the days start empty. <a href="{{ route('itinerary-templates.create') }}" class="bk-text-btn">Create a template</a></p>
                @endif
            </x-fm.panel>

            @if ($existingDays->isNotEmpty())
                <x-fm.panel tone="is-action" icon="action" title="This replaces the current itinerary">
                    <p class="bld-old">The trip already has {{ $existingDays->count() }} {{ Str::plural('day', $existingDays->count()) }} with {{ $activities }} {{ Str::plural('activity', $activities) }}, including anything added by hand. They will be deleted and cannot be brought back.</p>
                    <div class="fm-field">
                        <label class="fm-check"><input type="checkbox" name="confirm_replace" value="1" required aria-describedby="confirm_replace-error"> Delete the current itinerary and build a new one</label>
                        <x-fm.error name="confirm_replace" />
                    </div>
                </x-fm.panel>
            @endif
        </div>
    </x-fm.form>
@endsection
