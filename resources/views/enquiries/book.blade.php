@extends('layouts.app')

@section('title', 'Start the trip')

@section('content')
    <x-fm.form title="Start the trip" :action="route('enquiries.book.store', $enquiry)" :back="route('enquiries.show', $enquiry)" back-label="Back to enquiry" submit="Start trip" saving="Starting the trip…"
        :summary="['destination' => 'Destination', 'dates' => 'Dates', 'travellers_count' => 'Travellers', 'hotel_ids' => 'Hotel', 'rooms' => 'Rooms']">
        <x-slot:intro>
            Filled in from {{ $enquiry->customer->name }}'s enquiry. Check the dates, tick the hotel and any cab, then press <strong>Start trip</strong>. Prices, payments and supplier answers come next, on the trip page. Leave out what is not decided.
            @if (! $journey->start_date && $enquiry->travel_month) They want to travel in <strong>{{ $enquiry->travel_month->format('F Y') }}</strong>; the exact dates are still open. @endif
        </x-slot:intro>

        <x-fm.cols>
        <x-fm.panel tone="is-bookings" icon="people" title="Customer">
            <div class="fm-picked">
                <div class="fm-picked-text">
                    <p class="fm-picked-title">{{ $enquiry->customer->name }}</p>
                    <p class="fm-picked-meta">{{ $enquiry->customer->phone }}</p>
                </div>
                <span class="ix-tag hue-blue">From the enquiry</span>
            </div>
        </x-fm.panel>

        <x-fm.panel tone="is-opportunities" icon="departures" title="The journey">
            <div class="fm-grid">
                <x-fm.field name="destination" label="Destination" wide required :value="$journey->destination" :list="$destinations" autocomplete="off" maxlength="255" />
                <x-fm.dates :start="$journey->start_date" :end="$journey->end_date" />
                <x-fm.stepper name="travellers_count" label="Travellers" :min="1" :max="200" :value="$travellers" />
            </div>
        </x-fm.panel>

        <x-slot:side>
        <x-fm.panel tone="is-invoices" icon="services" title="Hotel" optional>
            <div class="fm-grid">
                <x-fm.hotels :chosen="$chosen" :asked="$asked" label="Which hotel are you booking?" booking />
                <x-fm.stepper name="rooms" label="Rooms (in each hotel)" :min="1" :max="200" :value="$enquiry->rooms" />
                <x-fm.field name="meal_plan" label="Meals" :value="$enquiry->meal_plan" wide autocomplete="off" maxlength="100" placeholder="Pick one below or describe it">
                    <x-fm.chips for="meal_plan" label="Meal plans" :options="collect(['Room only', 'Breakfast', 'Breakfast and dinner', 'All meals'])->mapWithKeys(fn ($meal) => [$meal => $meal])" />
                </x-fm.field>
                @if ($enquiry->hotel_category) <p class="fm-note is-wide">They asked for: {{ $enquiry->hotel_category }}</p> @endif
            </div>
        </x-fm.panel>

        <x-fm.panel tone="is-activity" icon="activity" title="Transport" optional>
            @if ($enquiry->transport_required && collect($enquiry->transport_needs)->isEmpty())
                <p class="fm-warn">They said they need a cab. Tick what kind.</p>
            @endif
            <x-fm.rides :value="$enquiry->transport_needs" />
            <p class="fm-note">Each one is added to the trip. You choose the driver or cab company there.</p>
        </x-fm.panel>
        </x-slot:side>
        </x-fm.cols>
    </x-fm.form>
@endsection
