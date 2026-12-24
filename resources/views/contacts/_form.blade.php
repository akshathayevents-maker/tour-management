{{-- The new and edit pages of a contact. $contact is set when editing. --}}
@php
    $contact ??= null;
    $suggestions = app(App\Services\FormSuggestionService::class);
    $customerChoice = old('customer_id', $contact?->customer_id);
    $customer = $customerChoice ? App\Models\Customer::query()->find($customerChoice) : null;
    $introducer = old('introduced_by_contact_id', $contact?->introduced_by_contact_id ? 'contact:'.$contact->introduced_by_contact_id : null);
    $introducerItem = $introducer ? app(App\Services\ReferrerService::class)->selectedItem((string) $introducer) : null;
    $tagValue = old('tags', $contact?->tags ? implode(', ', $contact->tags) : '');
    $tagValue = is_array($tagValue) ? implode(', ', $tagValue) : $tagValue;
@endphp

    <x-fm.form :title="$contact ? 'Edit contact' : 'New contact'" :action="$contact ? route('contacts.update', $contact) : route('contacts.store')" :method="$contact ? 'PUT' : null"
        :back="$contact ? route('contacts.show', $contact) : route('contacts.index')" :back-label="$contact ? 'Back to contact' : 'All contacts'"
        :submit="$contact ? 'Save changes' : 'Add contact'" :another="$contact ? null : route('contacts.store', ['then' => 'another'])"
        :summary="['name' => 'Name', 'category' => 'Kind', 'organisation' => 'Organisation', 'phone' => 'Phone', 'city' => 'City']">
        <x-slot:intro>{{ $contact ? "Changing {$contact->name}'s details. Their referrals stay credited to them." : 'Name and what they are to you are enough to save.' }}</x-slot:intro>

        <x-fm.cols>
        <x-fm.panel tone="is-bookings" icon="people" title="Who they are">
            <div class="fm-grid">
                <x-fm.field name="name" label="Name" required :value="$contact?->name" :autofocus="! $contact" autocomplete="off" autocapitalize="words" maxlength="255" placeholder="Full name" />
                <x-fm.field name="organisation" label="Organisation" :value="$contact?->organisation" autocomplete="off" maxlength="255" placeholder="Hotel, agency or company" />
                <x-fm.choices name="category" label="They are a" required :value="$contact?->category?->value ?? request('category', 'referral_partner')"
                    :options="collect(App\Enums\ContactCategory::cases())->mapWithKeys(fn ($c) => [$c->value => $c->label()])" />
            </div>
        </x-fm.panel>

        <x-fm.panel tone="is-opportunities" icon="departures" title="How to reach them" optional>
            <div class="fm-grid">
                <x-fm.field name="phone" label="Phone" type="tel" inputmode="tel" :value="$contact?->phone" autocomplete="off" maxlength="30"
                    data-fm-duplicates="{{ route('duplicates.lookup', ['kind' => 'contact', 'except' => $contact?->getRouteKey()]) }}" />
                <x-fm.field name="whatsapp" label="WhatsApp" type="tel" inputmode="tel" :value="$contact?->whatsapp" autocomplete="off" maxlength="30">
                    <label class="fm-same"><input type="checkbox" data-fm-same="phone" data-target="whatsapp"> Same as phone</label>
                </x-fm.field>
                <x-fm.field name="email" label="Email" type="email" inputmode="email" :value="$contact?->email" autocomplete="off" autocapitalize="off" maxlength="255" />
                <x-fm.field name="city" label="City" :value="$contact?->city" :list="$cities" autocomplete="off" autocapitalize="words" maxlength="255" />
            </div>
        </x-fm.panel>

        <x-slot:side>
        <x-fm.panel tone="is-invoices" icon="checklist" title="Worth remembering" optional>
            <div class="fm-grid">
                <x-fm.field name="preferences" label="What they care about" type="textarea" wide rows="2" :value="$contact?->preferences" maxlength="2000" placeholder="Prefers WhatsApp, sends families, wants a call before quoting" />
                <x-fm.field name="commission_terms" label="Commission agreed" wide :value="$contact?->commission_terms" maxlength="500" placeholder="5% of the package, paid after the trip" />
                <x-fm.field name="tags" label="Tags" wide :value="$tagValue" autocomplete="off" maxlength="300" placeholder="weddings, goa, corporate">
                    @if ($tags->isNotEmpty()) <p class="fm-note">Used before: {{ $tags->take(8)->join(', ') }}</p> @endif
                    <p class="fm-note">Separate with commas. Up to {{ App\Models\Contact::MAX_TAGS }}.</p>
                </x-fm.field>
                <x-fm.field name="notes" label="Notes" type="textarea" wide :value="$contact?->notes" maxlength="5000" placeholder="Anything the team should know" />
            </div>
        </x-fm.panel>

        <x-fm.panel class="is-grow" tone="is-activity" icon="activity" title="How you know them" optional>
            <div class="fm-grid">
                <div class="is-wide">
                    <x-fm.picker name="introduced_by_contact_id" label="Introduced by" :required="false" :url="route('contacts.lookup', ['contacts_only' => 1, 'except' => $contact?->id])"
                        :initial="['items' => collect(), 'total' => 0]" :selected="$introducerItem" placeholder="Type a contact's name" noun="contact" list-title="Type to find a contact" empty-text="Type to find who introduced them." />
                </div>
                <x-fm.field name="introduced_note" label="Where you met" wide :value="$contact?->introduced_note" maxlength="255" placeholder="Travel fair in Chennai, 2025" />
                <div class="is-wide">
                    <x-fm.picker name="customer_id" label="Also a customer?" :required="false" :url="route('customers.lookup')" :initial="$suggestions->customers()"
                        :selected="$customer ? $suggestions->customerItem($customer) : null" placeholder="Name or phone number" noun="customer" list-title="Newest customers" empty-text="No customers yet." />
                    <p class="fm-note">Links this contact to the customer. Nothing is copied, and each customer has one contact.</p>
                </div>
                @if (! $contact && $staff->count() > 1)
                    <div class="fm-field is-wide">
                        <label for="owner_id" class="bk-label">Looked after by</label>
                        <select id="owner_id" name="owner_id" class="bk-input">
                            @foreach ($staff as $person)
                                <option value="{{ $person->id }}" @selected((string) old('owner_id', auth()->id()) === (string) $person->id)>{{ $person->name }}{{ $person->id === auth()->id() ? ' (you)' : '' }}</option>
                            @endforeach
                            <option value="" @selected(session()->hasOldInput() && blank(old('owner_id')))>Nobody yet</option>
                        </select>
                        <x-fm.error name="owner_id" />
                    </div>
                @endif
            </div>
        </x-fm.panel>
        </x-slot:side>
        </x-fm.cols>
    </x-fm.form>
