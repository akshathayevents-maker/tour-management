@extends('layouts.app')

@section('title', 'New customer')

@section('content')
    <x-fm.form title="New customer" :action="route('customers.store')" :back="route('customers.index')" back-label="All customers"
        submit="Create customer" :another="route('customers.store', ['then' => 'another'])"
        :summary="['name' => 'Name', 'phone' => 'Phone', 'whatsapp' => 'WhatsApp', 'email' => 'Email', 'city' => 'City', 'country' => 'Country']">
        <x-slot:intro>Name and phone are enough to save. After that you can start an enquiry or a booking for them.</x-slot:intro>

        <x-fm.cols>
        <x-fm.panel tone="is-bookings" icon="people" title="Contact">
            <div class="fm-grid">
                <x-fm.field name="name" label="Name" required autofocus autocomplete="off" autocapitalize="words" maxlength="255" enterkeyhint="next" placeholder="Full name" />
                <x-fm.field name="phone" label="Phone" type="tel" inputmode="tel" required autocomplete="off" maxlength="30"
                    data-fm-duplicates="{{ route('duplicates.lookup', ['kind' => 'customer']) }}" />
                <x-fm.field name="whatsapp" label="WhatsApp" type="tel" inputmode="tel" autocomplete="off" maxlength="30">
                    <label class="fm-same"><input type="checkbox" data-fm-same="phone" data-target="whatsapp"> Same as phone</label>
                </x-fm.field>
                <x-fm.field name="email" label="Email" type="email" inputmode="email" autocomplete="off" autocapitalize="off" maxlength="255" placeholder="For quotations and invoices" />
            </div>
        </x-fm.panel>

        <x-slot:side>
        <x-fm.panel tone="is-opportunities" icon="departures" title="Where they live" optional>
            <div class="fm-grid">
                <x-fm.field name="city" label="City" :list="$cities" autocomplete="off" autocapitalize="words" maxlength="255">
                    @if ($cities->isNotEmpty())
                        <x-fm.chips for="city" label="Cities you use most" :options="$cities->take(4)->mapWithKeys(fn ($city) => [$city => $city])" />
                    @endif
                </x-fm.field>
                <x-fm.field name="country" label="Country" :list="$countries" autocomplete="off" autocapitalize="words" maxlength="255">
                    @if ($countries->isNotEmpty())
                        <x-fm.chips for="country" label="Countries you use most" :options="$countries->take(3)->mapWithKeys(fn ($country) => [$country => $country])" />
                    @endif
                </x-fm.field>
            </div>
        </x-fm.panel>

        <x-fm.panel class="is-grow" tone="is-activity" icon="checklist" title="Worth remembering" optional>
            <div class="fm-grid">
                <x-fm.field name="notes" label="Notes" type="textarea" wide maxlength="5000" placeholder="Food preferences, anniversaries, seat choice, who referred them" />
            </div>
        </x-fm.panel>
        </x-slot:side>
        </x-fm.cols>
    </x-fm.form>
@endsection
