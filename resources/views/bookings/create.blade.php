@extends('layouts.app')

@section('title', 'New booking')

@php
    $selectedTrip = $trip ? app(App\Services\FormSuggestionService::class)->tripItem($trip) : null;
@endphp

@section('content')
    <x-fm.form title="New booking" :action="route('bookings.store')" :back="route('bookings.index')" back-label="All bookings" submit="Create booking" saving="Creating booking…"
        :summary="['trip_customer' => 'Customer', 'trip_title' => 'Trip', 'dates' => 'Dates', 'people' => 'Travellers']">
        <x-slot:intro>Confirm a trip you have planned, or enter customer and trip together. It is saved as confirmed, with no quotation needed.</x-slot:intro>

        <div class="fm-modes" role="radiogroup" aria-label="What are you booking?" data-fm-modes>
            <label class="fm-mode hue-blue">
                <input type="radio" name="trip_mode" value="existing" @checked($mode !== 'new')>
                <span><b>A trip already planned</b><small>{{ $trips['total'] === 0 ? 'None waiting for a booking' : $trips['total'].' waiting for a booking' }}</small></span>
            </label>
            <label class="fm-mode hue-amber">
                <input type="radio" name="trip_mode" value="new" @checked($mode === 'new')>
                <span><b>A new trip</b><small>Creates the trip and the booking</small></span>
            </label>
        </div>

        <fieldset class="fm-set" data-fm-mode="existing" @if ($mode === 'new') hidden disabled @endif>
            <x-fm.panel tone="is-bookings" icon="bookings" title="Choose the trip" :sub="$forCustomer ? 'Showing trips for '.$forCustomer->name : 'The customer comes with it'">
                <x-fm.picker name="trip_id" label="Find the trip" :url="route('trips.lookup', array_filter(['customer_id' => $forCustomer?->getRouteKey()]))" :initial="$trips" :selected="$selectedTrip"
                    placeholder="Destination, customer name or phone" noun="trip" list-title="Waiting for a booking" empty-text="No trip is waiting for a booking. Search to find booked ones, or choose “A new trip” above." />
                <input type="hidden" name="customer_id" value="{{ $selectedTrip['customer_id'] ?? '' }}" data-fm-trip-customer>
            </x-fm.panel>
        </fieldset>

        <fieldset class="fm-set" data-fm-mode="new" @if ($mode !== 'new') hidden disabled @endif>
            <x-fm.cols>
            <x-fm.panel tone="is-bookings" icon="people" title="Customer">
                <x-fm.customer :customers="$customers" :customer="$customer" />
            </x-fm.panel>

            <x-slot:side>
            <x-fm.panel tone="is-opportunities" icon="departures" title="The journey">
                <div class="fm-grid">
                    <x-fm.field name="destination" label="Destination" wide required :list="$destinations" autocomplete="off" maxlength="255" placeholder="Where are they going?">
                        @if ($destinations->isNotEmpty())
                            <x-fm.chips for="destination" label="Your popular destinations" :options="$destinations->take(6)->mapWithKeys(fn ($place) => [$place => $place])" />
                        @endif
                    </x-fm.field>
                    <x-fm.dates />
                    <x-fm.stepper name="travellers_count" label="Travellers" :min="1" :max="200" />
                </div>
            </x-fm.panel>
            </x-slot:side>
            </x-fm.cols>
        </fieldset>
    </x-fm.form>
@endsection
