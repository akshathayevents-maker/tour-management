@extends('layouts.app')

@section('title', 'New supplier')

@section('content')
    <x-fm.form title="New supplier" :action="route('suppliers.store')" :back="route('suppliers.index')" back-label="All suppliers"
        submit="Create supplier" :another="route('suppliers.store', ['then' => 'another'])"
        :summary="['name' => 'Name', 'type' => 'Type', 'operating_location' => 'Location', 'phone' => 'Phone', 'whatsapp' => 'WhatsApp', 'email' => 'Email', 'payment_terms' => 'Payment terms']">
        <x-slot:intro>Only the name is required. Type and location help the right supplier show up when you add services to a booking.</x-slot:intro>

        <x-fm.cols>
        <x-fm.panel tone="is-opportunities" icon="services" title="What they provide">
            <div class="fm-grid">
                <x-fm.field name="name" label="Supplier name" wide required autofocus autocomplete="off" autocapitalize="words" maxlength="255" enterkeyhint="next" placeholder="Business name"
                    data-fm-duplicates="{{ route('duplicates.lookup', ['kind' => 'supplier']) }}" data-param="name" />
                <x-fm.choices name="type" label="Type" :value="request('type')"
                    :options="collect(App\Enums\SupplierType::cases())->mapWithKeys(fn ($type) => [$type->value => $type->label()])" />
                <x-fm.field name="operating_location" label="Location" wide :value="request('operating_location')" :list="$locations" autocomplete="off" autocapitalize="words" maxlength="255" placeholder="City or area they work in">
                    @if ($locations->isNotEmpty())
                        <x-fm.chips for="operating_location" label="Locations you use most" :options="$locations->take(6)->mapWithKeys(fn ($place) => [$place => $place])" />
                    @endif
                </x-fm.field>
            </div>
        </x-fm.panel>

        <x-fm.panel class="is-end" tone="is-money" icon="suppliers" title="How you pay them" optional>
            <div class="fm-grid">
                <x-fm.field name="payment_terms" label="Payment terms" wide autocomplete="off" maxlength="255" placeholder="Pick one below or write your own">
                    <x-fm.chips for="payment_terms" label="Common payment terms" :options="collect(['Full payment in advance', '50% advance, rest on arrival', 'Pay on arrival', '7 days after service', '30 days credit'])->mapWithKeys(fn ($terms) => [$terms => $terms])" />
                </x-fm.field>
            </div>
        </x-fm.panel>

        <x-slot:side>
        <x-fm.panel tone="is-bookings" icon="people" title="How to reach them" optional>
            <div class="fm-grid">
                <x-fm.field name="phone" label="Phone" type="tel" inputmode="tel" autocomplete="off" maxlength="30"
                    data-fm-duplicates="{{ route('duplicates.lookup', ['kind' => 'supplier']) }}" />
                <x-fm.field name="whatsapp" label="WhatsApp" type="tel" inputmode="tel" autocomplete="off" maxlength="30">
                    <label class="fm-same"><input type="checkbox" data-fm-same="phone" data-target="whatsapp"> Same as phone</label>
                </x-fm.field>
                <x-fm.field name="email" label="Email" type="email" inputmode="email" wide autocomplete="off" autocapitalize="off" maxlength="255" placeholder="For reservations and vouchers" />
            </div>
        </x-fm.panel>

        <x-fm.panel class="is-grow is-end" tone="is-neutral" icon="checklist" title="Worth remembering" optional>
            <div class="fm-grid">
                <x-fm.field name="notes" label="Notes" type="textarea" wide maxlength="5000" placeholder="Contact person, rates, what they are good at" />
            </div>
        </x-fm.panel>
        </x-slot:side>
        </x-fm.cols>
    </x-fm.form>
@endsection
