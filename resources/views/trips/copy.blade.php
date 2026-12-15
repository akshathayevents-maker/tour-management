@extends('layouts.app')

@section('title', 'Copy trip')

@section('content')
@php
    $days = $trip->itinerary?->days ?? collect();
    $activities = $days->sum(fn ($day) => $day->items->count());
    $hasNotes = filled($trip->itinerary?->notes) || $days->contains(fn ($day) => filled($day->notes) || $day->items->contains(fn ($item) => filled($item->notes)));
    $nights = $trip->start_date && $trip->end_date ? (int) $trip->start_date->diffInDays($trip->end_date) : null;
    $unpriced = $services->whereNull('sell_price')->count();
    $people = $trip->travellers_count;
@endphp
    <x-fm.form title="Copy trip" :action="route('trips.copy.store', $trip)" :back="route('trips.show', $trip)" back-label="Back to trip" submit="Create the copy"
        :summary="['customer_id' => 'Customer', 'destination' => 'Destination', 'dates' => 'Dates', 'travellers_count' => 'Travellers']">
        <x-slot:intro>
            Makes a new trip from <strong>{{ $trip->destination }}</strong>, trip #{{ $trip->number }}{{ $trip->customer ? ' for '.$trip->customer->name : '' }}. The old trip stays as it is.
        </x-slot:intro>

        <x-fm.cols>
            <x-fm.panel tone="is-bookings" icon="people" title="Who is it for?">
                <x-fm.customer :customers="$customers" :customer="$customer" />
            </x-fm.panel>

            <x-fm.panel tone="is-money" icon="checklist" title="What to copy">
                @if ($days->isEmpty() && $services->isEmpty())
                    <p class="fm-note">This trip has no day plan or prices yet. Only the destination, length and number of travellers are copied.</p>
                @endif

                @if ($days->isNotEmpty())
                    <div class="copy-part">
                        <input type="hidden" name="copy_plan" value="0">
                        <label class="fm-check"><input type="checkbox" name="copy_plan" value="1" @checked(old('copy_plan', '1') === '1')>
                            Day plan: {{ $days->count() }} {{ Str::plural('day', $days->count()) }}, {{ $activities }} {{ Str::plural('activity', $activities) }}</label>
                        @if ($hasNotes) <p class="fm-note">Notes are copied too. Check them for anything about the last customer.</p> @endif
                    </div>
                @endif

                @if ($services->isNotEmpty())
                    <div class="copy-part">
                        <input type="hidden" name="copy_prices" value="0">
                        <label class="fm-check"><input type="checkbox" name="copy_prices" value="1" @checked(old('copy_prices', '1') === '1')>
                            Services and prices: {{ $services->count() }} {{ Str::plural('item', $services->count()) }}, total {{ number_format($services->sum('sell_price'), 2) }}</label>
                        <ul class="copy-list" tabindex="0" aria-label="Services to copy">
                            @foreach ($services as $service)
                                <li><span>{{ $service['description'] }}</span> <b>{{ $service['sell_price'] === null ? 'No price' : number_format($service['sell_price'], 2) }}</b></li>
                            @endforeach
                        </ul>
                        <p class="fm-note">
                            These go into a draft quotation. Check the prices before you send it{{ $people ? ': they were for '.$people.' '.Str::plural('traveller', $people) : '' }}.
                            @if ($unpriced) {{ $unpriced === 1 ? '1 item has' : $unpriced.' items have' }} no price and will start at 0.00. @endif
                        </p>
                    </div>
                @endif

                <p class="fm-note">Not copied: traveller names, suppliers, payments and follow-ups.</p>
            </x-fm.panel>

            <x-slot:side>
                <x-fm.panel tone="is-opportunities" icon="departures" title="The new journey">
                    <div class="fm-grid">
                        <x-fm.field name="destination" label="Destination" wide required :value="$trip->destination" :list="$destinations" autocomplete="off" maxlength="255" />
                        <x-fm.dates :nights="$nights" />
                        <x-fm.stepper name="travellers_count" label="Travellers" :min="1" :max="200" :value="$people" />
                    </div>
                </x-fm.panel>
            </x-slot:side>
        </x-fm.cols>
    </x-fm.form>
@endsection
