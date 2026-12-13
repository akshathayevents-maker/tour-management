@extends('layouts.app')

@section('title', 'New trip')

@section('content')
    <x-fm.form title="New trip" :action="route('trips.store')" :back="$enquiry ? route('enquiries.show', $enquiry) : route('trips.index')" :back-label="$enquiry ? 'Back to enquiry' : 'All trips'" submit="Create trip"
        :summary="['customer_id' => 'Customer', 'destination' => 'Destination', 'dates' => 'Dates', 'travellers_count' => 'Travellers']">
        <x-slot:intro>
            @if ($enquiry)
                Filled in from {{ $customer->name }}'s enquiry. Check it, change what is different, and save.
                @if (! $enquiry->start_date && $enquiry->travel_month) They want to travel in <strong>{{ $enquiry->travel_month->format('F Y') }}</strong>; the exact dates are still open. @endif
            @else
                Customer and destination are enough to save. You build the itinerary and quotation on the next page.
            @endif
        </x-slot:intro>

        <x-fm.cols>
        <x-fm.panel tone="is-bookings" icon="people" title="Customer">
            @if ($enquiry)
                <input type="hidden" name="enquiry_id" value="{{ $enquiry->id }}">
                <input type="hidden" name="customer_id" value="{{ $customer->id }}" data-title="{{ $customer->name }}">
                <div class="fm-picked">
                    <div class="fm-picked-text">
                        <p class="fm-picked-title">{{ $customer->name }}</p>
                        <p class="fm-picked-meta">{{ $customer->phone }}</p>
                    </div>
                    <span class="ix-tag hue-blue">From the enquiry</span>
                </div>
            @else
                <x-fm.customer :customers="$customers" :customer="$customer" />
            @endif
        </x-fm.panel>

        <x-slot:side>
        <x-fm.panel tone="is-opportunities" icon="departures" title="The journey">
            <div class="fm-grid">
                <x-fm.field name="destination" label="Destination" wide required :value="$enquiry?->destination" :list="$destinations" autocomplete="off" maxlength="255" placeholder="Where are they going?">
                    @if ($destinations->isNotEmpty())
                        <x-fm.chips for="destination" label="Your popular destinations" :options="$destinations->take(6)->mapWithKeys(fn ($place) => [$place => $place])" />
                    @endif
                </x-fm.field>
                <x-fm.dates :start="$enquiry?->start_date" :end="$enquiry?->end_date" />
                <x-fm.stepper name="travellers_count" label="Travellers" :min="1" :max="200" :value="($enquiry?->adults + $enquiry?->children) ?: null" />
            </div>
        </x-fm.panel>
        </x-slot:side>
        </x-fm.cols>
    </x-fm.form>
@endsection
