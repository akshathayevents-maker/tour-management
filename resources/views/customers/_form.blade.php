{{-- The new and edit pages of a customer. $customer is set when editing. --}}
@php $customer ??= null; @endphp

    <x-fm.form :title="$customer ? 'Edit customer' : 'New customer'" :action="$customer ? route('customers.update', $customer) : route('customers.store')" :method="$customer ? 'PUT' : null"
        :back="$customer ? route('customers.show', $customer) : route('customers.index')" :back-label="$customer ? 'Back to customer' : 'All customers'"
        :submit="$customer ? 'Save changes' : 'Create customer'" :another="$customer ? null : route('customers.store', ['then' => 'another'])"
        :summary="['name' => 'Name', 'phone' => 'Phone', 'whatsapp' => 'WhatsApp', 'email' => 'Email', 'city' => 'City', 'country' => 'Country']">
        <x-slot:intro>{{ $customer ? "Changing {$customer->name}'s details. Invoices already issued keep the old name." : 'Name and phone are enough to save. After that you can start an enquiry or a booking for them.' }}</x-slot:intro>

        <x-fm.cols>
        <x-fm.panel tone="is-bookings" icon="people" title="Contact">
            <div class="fm-grid">
                <x-fm.field name="name" label="Name" required :value="$customer?->name" :autofocus="! $customer" autocomplete="off" autocapitalize="words" maxlength="255" enterkeyhint="next" placeholder="Full name" />
                <x-fm.field name="phone" label="Phone" type="tel" inputmode="tel" required :value="$customer?->phone" autocomplete="off" maxlength="30"
                    data-fm-duplicates="{{ route('duplicates.lookup', ['kind' => 'customer', 'except' => $customer?->getRouteKey()]) }}" />
                <x-fm.field name="whatsapp" label="WhatsApp" :value="$customer?->whatsapp" type="tel" inputmode="tel" autocomplete="off" maxlength="30">
                    <label class="fm-same"><input type="checkbox" data-fm-same="phone" data-target="whatsapp"> Same as phone</label>
                </x-fm.field>
                <x-fm.field name="email" label="Email" :value="$customer?->email" type="email" inputmode="email" autocomplete="off" autocapitalize="off" maxlength="255" placeholder="For quotations and invoices" />
            </div>
        </x-fm.panel>

        <x-slot:side>
        <x-fm.panel tone="is-opportunities" icon="departures" title="Where they live" optional>
            <div class="fm-grid">
                <x-fm.field name="city" label="City" :value="$customer?->city" :list="$cities" autocomplete="off" autocapitalize="words" maxlength="255">
                    @if ($cities->isNotEmpty())
                        <x-fm.chips for="city" label="Cities you use most" :options="$cities->take(4)->mapWithKeys(fn ($city) => [$city => $city])" />
                    @endif
                </x-fm.field>
                <x-fm.field name="country" label="Country" :value="$customer?->country" :list="$countries" autocomplete="off" autocapitalize="words" maxlength="255">
                    @if ($countries->isNotEmpty())
                        <x-fm.chips for="country" label="Countries you use most" :options="$countries->take(3)->mapWithKeys(fn ($country) => [$country => $country])" />
                    @endif
                </x-fm.field>
            </div>
        </x-fm.panel>

        <x-fm.panel tone="is-invoices" icon="bookings" title="Billing and GST" sub="Only for business customers who need a GST bill" optional>
            <div class="fm-grid">
                <x-fm.field name="billing_name" label="Name on the bill" :value="$customer?->billing_name" wide autocomplete="off" maxlength="255" placeholder="Company name, if not their own name" />
                <x-fm.field name="gstin" label="GST number" :value="$customer?->gstin" autocomplete="off" autocapitalize="characters" maxlength="20" placeholder="33ABCDE1234F1Z5" />
                <x-fm.state :value="$customer?->state_code" empty="From GST number" />
                <x-fm.field name="billing_address" label="Billing address" type="textarea" wide :value="$customer?->billing_address" maxlength="500" rows="2" placeholder="Printed on their invoices. You can still change it on each invoice." />
            </div>
        </x-fm.panel>

        <x-fm.panel class="is-grow" tone="is-activity" icon="checklist" title="Worth remembering" optional>
            <div class="fm-grid">
                <x-fm.field name="notes" label="Notes" type="textarea" wide :value="$customer?->notes" maxlength="5000" placeholder="Food preferences, anniversaries, seat choice, who referred them" />
            </div>
        </x-fm.panel>
        </x-slot:side>
        </x-fm.cols>
    </x-fm.form>
