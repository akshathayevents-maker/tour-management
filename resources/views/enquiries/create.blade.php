@extends('layouts.app')

@section('title', 'New enquiry')

@php
    $pick = fn (string ...$values) => collect($values)->mapWithKeys(fn ($value) => [$value => $value]);
@endphp

@section('content')
    <x-fm.form title="New enquiry" :action="route('enquiries.store')" :back="route('enquiries.index')" back-label="All enquiries" submit="Create enquiry"
        :summary="['customer_id' => 'Customer', 'destination' => 'Destination', 'dates' => 'Dates', 'people' => 'Travellers', 'budget' => 'Budget', 'hotel_category' => 'Hotel', 'meal_plan' => 'Meals', 'follow_up_on' => 'Reminder']">
        <x-slot:intro>Customer and destination are enough to save. New customers can be added right here.</x-slot:intro>

        <x-fm.cols>
        <x-fm.panel tone="is-bookings" icon="people" title="Customer">
            <x-fm.customer :customers="$customers" :customer="$customer" />
        </x-fm.panel>

        <x-fm.panel tone="is-opportunities" icon="departures" title="Destination and dates">
            <div class="fm-grid">
                <x-fm.field name="destination" label="Destination" wide required :list="$destinations" autocomplete="off" maxlength="255" placeholder="Where do they want to go?">
                    @if ($destinations->isNotEmpty())
                        <x-fm.chips for="destination" label="Your popular destinations" :options="$destinations->take(6)->mapWithKeys(fn ($place) => [$place => $place])" />
                    @endif
                </x-fm.field>
                <x-fm.dates />
            </div>
        </x-fm.panel>

        <x-fm.panel tone="is-money" icon="payments" title="Group and budget" optional>
            <div class="fm-grid is-three">
                <div class="is-wide">
                    <p class="fm-sub">Usual groups</p>
                    <div class="fm-chips" role="group" aria-label="Usual groups">
                        @foreach (['Solo' => [1, 0], 'Couple' => [2, 0], 'Family of 3' => [2, 1], 'Family of 4' => [2, 2]] as $label => [$adults, $children])
                            <button type="button" class="fm-chip" data-fm-set='@json(['adults' => $adults, 'children' => $children])' aria-pressed="false">{{ $label }}</button>
                        @endforeach
                    </div>
                </div>
                <x-fm.stepper name="adults" label="Adults" :max="50" />
                <x-fm.stepper name="children" label="Children" :max="50" />
                <x-fm.budget people="adults,children" />
            </div>
        </x-fm.panel>

        <x-slot:side>
        <x-fm.panel tone="is-invoices" icon="services" title="Stay, food and transport" optional>
            <div class="fm-grid">
                <x-fm.field name="hotel_category" label="Hotel" wide autocomplete="off" maxlength="100" placeholder="Pick one below or describe it">
                    <x-fm.chips for="hotel_category" label="Hotel categories" :options="$pick('3 star', '4 star', '5 star', 'Resort', 'Villa', 'Homestay')" />
                </x-fm.field>
                <x-fm.field name="meal_plan" label="Meals" wide autocomplete="off" maxlength="100" placeholder="Pick one below or describe it">
                    <x-fm.chips for="meal_plan" label="Meal plans" :options="$pick('Room only', 'Breakfast', 'Breakfast and dinner', 'All meals')" />
                </x-fm.field>
                <div class="fm-field is-wide">
                    <label class="fm-check"><input type="checkbox" name="transport_required" value="1" @checked(old('transport_required'))> They need transport</label>
                </div>
            </div>
        </x-fm.panel>

        <x-fm.panel class="is-grow" tone="is-activity" icon="activity" title="What happens next" optional>
            <div class="fm-grid">
                <x-fm.remind />
                <x-fm.field name="notes" label="Notes" type="textarea" wide maxlength="5000" placeholder="Special occasions, must-see places, things to avoid" />
            </div>
        </x-fm.panel>
        </x-slot:side>
        </x-fm.cols>
    </x-fm.form>
@endsection
