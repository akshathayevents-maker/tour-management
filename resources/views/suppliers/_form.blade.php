{{-- The new and edit pages of a supplier. $supplier is set when editing. --}}
@php $supplier ??= null; @endphp

    <x-fm.form :title="$supplier ? 'Edit supplier' : 'New supplier'" :action="$supplier ? route('suppliers.update', $supplier) : route('suppliers.store')" :method="$supplier ? 'PUT' : null"
        :back="$supplier ? route('suppliers.show', $supplier) : route('suppliers.index')" :back-label="$supplier ? 'Back to supplier' : 'All suppliers'"
        :submit="$supplier ? 'Save changes' : 'Create supplier'" :another="$supplier ? null : route('suppliers.store', ['then' => 'another'])"
        :summary="['name' => 'Name', 'type' => 'Type', 'hotel_category' => 'Hotel type', 'operating_location' => 'Location', 'phone' => 'Phone', 'whatsapp' => 'WhatsApp', 'email' => 'Email', 'payment_terms' => 'Payment terms']">
        <x-slot:intro>{{ $supplier ? "Changing {$supplier->name}'s details." : 'Only the name is required. Type and location help the right supplier show up when you add services to a booking.' }}</x-slot:intro>

        <x-fm.cols>
        <x-fm.panel tone="is-opportunities" icon="services" title="What they provide">
            <div class="fm-grid">
                <x-fm.field name="name" label="Supplier name" wide required :value="$supplier?->name" :autofocus="! $supplier" autocomplete="off" autocapitalize="words" maxlength="255" enterkeyhint="next" placeholder="Business name"
                    data-fm-duplicates="{{ route('duplicates.lookup', ['kind' => 'supplier', 'except' => $supplier?->getRouteKey()]) }}" data-param="name" />
                <x-fm.choices name="type" label="Type" :value="$supplier ? $supplier->type?->value : request('type')"
                    :options="collect(App\Enums\SupplierType::cases())->mapWithKeys(fn ($type) => [$type->value => $type->label()])->when($supplier, fn ($types) => $types->put('', 'Not set'))" />
                <div class="is-wide" data-fm-when="type" data-show="hotel" @unless (old('type', $supplier ? $supplier->type?->value : request('type')) === 'hotel') hidden @endunless>
                    <x-fm.field name="hotel_category" label="Hotel type" :value="$supplier?->hotel_category" autocomplete="off" maxlength="100" placeholder="Pick one below or describe it">
                        <x-fm.chips for="hotel_category" label="Hotel types" :options="collect(App\Models\Supplier::HOTEL_CATEGORIES)->mapWithKeys(fn ($kind) => [$kind => $kind])" />
                    </x-fm.field>
                    <p class="fm-note">Asked once here. Enquiries and bookings show it next to the hotel.</p>
                </div>
                <x-fm.field name="operating_location" label="Location" wide :value="$supplier ? $supplier->operating_location : request('operating_location')" :list="$locations" autocomplete="off" autocapitalize="words" maxlength="255" placeholder="City or area they work in">
                    @if ($locations->isNotEmpty())
                        <x-fm.chips for="operating_location" label="Locations you use most" :options="$locations->take(6)->mapWithKeys(fn ($place) => [$place => $place])" />
                    @endif
                </x-fm.field>
                @if ($supplier)
                    <div class="fm-field is-wide">
                        <input type="hidden" name="is_active" value="0">
                        <label class="fm-check"><input type="checkbox" name="is_active" value="1" @checked(old('is_active', $supplier->is_active))> You still work with them</label>
                        <p class="fm-note">Without the tick, they are not offered when you add services to a booking.</p>
                    </div>
                @endif
            </div>
        </x-fm.panel>

        <x-fm.panel class="is-end" tone="is-money" icon="suppliers" title="How you pay them" optional>
            <div class="fm-grid">
                <x-fm.field name="payment_terms" label="Payment terms" wide :value="$supplier?->payment_terms" autocomplete="off" maxlength="255" placeholder="Pick one below or write your own">
                    <x-fm.chips for="payment_terms" label="Common payment terms" :options="collect(['Full payment in advance', '50% advance, rest on arrival', 'Pay on arrival', '7 days after service', '30 days credit'])->mapWithKeys(fn ($terms) => [$terms => $terms])" />
                </x-fm.field>
            </div>
        </x-fm.panel>

        <x-slot:side>
        <x-fm.panel tone="is-bookings" icon="people" title="How to reach them" optional>
            <div class="fm-grid">
                <x-fm.field name="phone" label="Phone" :value="$supplier?->phone" type="tel" inputmode="tel" autocomplete="off" maxlength="30"
                    data-fm-duplicates="{{ route('duplicates.lookup', ['kind' => 'supplier', 'except' => $supplier?->getRouteKey()]) }}" />
                <x-fm.field name="whatsapp" label="WhatsApp" :value="$supplier?->whatsapp" type="tel" inputmode="tel" autocomplete="off" maxlength="30">
                    <label class="fm-same"><input type="checkbox" data-fm-same="phone" data-target="whatsapp"> Same as phone</label>
                </x-fm.field>
                <x-fm.field name="email" label="Email" :value="$supplier?->email" type="email" inputmode="email" wide autocomplete="off" autocapitalize="off" maxlength="255" placeholder="For reservations and vouchers" />
            </div>
        </x-fm.panel>

        <x-fm.panel class="is-grow is-end" tone="is-neutral" icon="checklist" title="Worth remembering" optional>
            <div class="fm-grid">
                <x-fm.field name="notes" label="Notes" type="textarea" wide :value="$supplier?->notes" maxlength="5000" placeholder="Contact person, rates, what they are good at" />
            </div>
        </x-fm.panel>
        </x-slot:side>
        </x-fm.cols>
    </x-fm.form>
