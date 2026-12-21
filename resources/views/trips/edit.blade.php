@extends('layouts.app')

@section('title', 'Edit trip')

@section('content')
    <x-fm.form title="Edit trip" :action="route('trips.update', $trip)" method="PUT" :back="route('trips.show', $trip)" back-label="Back to trip" submit="Save changes"
        :summary="['status' => 'Status', 'destination' => 'Destination', 'dates' => 'Dates', 'travellers_count' => 'Travellers']">
        <x-slot:intro>Changing {{ $trip->customer->name }}'s trip to {{ $trip->destination }}.</x-slot:intro>

        <x-fm.cols>
        <x-fm.panel tone="is-opportunities" icon="departures" title="The journey">
            <div class="fm-grid">
                <x-fm.field name="destination" label="Destination" wide required :value="$trip->destination" :list="$destinations" autocomplete="off" maxlength="255" />
                <x-fm.dates :start="$trip->start_date" :end="$trip->end_date" />
                <x-fm.stepper name="travellers_count" label="Travellers" :min="1" :max="200" :value="$trip->travellers_count" />
            </div>
        </x-fm.panel>

        <x-slot:side>
        <x-fm.panel tone="is-bookings" icon="people" title="Customer">
            <div class="fm-picked">
                <div class="fm-picked-text">
                    <p class="fm-picked-title">{{ $trip->customer->name }}</p>
                    <p class="fm-picked-meta">{{ $trip->customer->phone }}</p>
                </div>
                <a href="{{ route('customers.show', $trip->customer) }}" class="bk-btn is-small">Open customer</a>
            </div>
        </x-fm.panel>

        <x-fm.panel tone="is-activity" icon="activity" title="Where it stands">
            <div class="fm-grid">
                <x-fm.choices name="status" label="Status" required :value="$trip->status->value"
                    :options="collect(App\Enums\TripStatus::cases())->mapWithKeys(fn ($status) => [$status->value => $status->label()])" />
                @if ($booking)
                    <p class="fm-note is-wide">This changes the trip only. <a href="{{ route('bookings.show', $booking) }}" class="dash-link">Booking #{{ $booking->number }}</a> and the dates set on its services stay as they are.</p>
                @endif
            </div>
        </x-fm.panel>
        </x-slot:side>
        </x-fm.cols>
    </x-fm.form>
@endsection
