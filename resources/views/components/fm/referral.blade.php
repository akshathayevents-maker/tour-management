{{--
    "How they found you" on the enquiry and lead forms. `referral` comes from
    ReferrerService::formData(). `full` adds the source, the referral type and
    notes (the enquiry form); the lead form has its own source already.
--}}
@props(['referral', 'record' => null, 'full' => true])
@php
    $selected = $referral['selected'];
    $adding = ! $selected && filled(old('new_referrer_name'));
    $named = $selected || $adding;
    $categories = collect(App\Enums\ContactCategory::cases())->reject(fn ($c) => $c === App\Enums\ContactCategory::PastCustomer)
        ->mapWithKeys(fn ($c) => [$c->value => $c->label()]);
@endphp

<input type="hidden" name="referral_shown" value="1">
<div class="fm-grid">
    @if ($full)
        <x-fm.choices name="source" label="How did they find you?" :value="$record?->source?->value ?? ($selected && ! $record ? (str_starts_with((string) $selected['id'], 'customer:') ? 'existing_customer' : 'referral') : '')"
            :options="['' => 'Not known', ...collect(App\Enums\LeadSource::cases())->mapWithKeys(fn ($s) => [$s->value => $s->label()])->all()]" />
    @endif

    <div class="is-wide" data-fm-referrer>
        <div data-referrer-existing @if ($adding) hidden @endif>
            <x-fm.picker name="referrer" label="Who referred them?" :required="false" :url="route('contacts.lookup')" :initial="$referral['initial']" :selected="$selected"
                placeholder="Name, organisation or phone" noun="contact" list-title="Contacts who send you the most" empty-text="No contacts yet. Add the person who referred them.">
                <button type="button" class="bk-btn fm-new" data-referrer-new>+ New contact</button>
                <p class="fm-note">Leave empty if nobody referred them. Customers can be picked too.</p>
            </x-fm.picker>
        </div>

        <div data-referrer-fields @unless ($adding) hidden @endunless>
            <div class="fm-grid">
                <x-fm.field name="new_referrer_name" label="Who referred them?" autocomplete="off" autocapitalize="words" maxlength="255" placeholder="Their name" />
                <x-fm.field name="new_referrer_phone" label="Their phone" type="tel" inputmode="tel" autocomplete="off" maxlength="30"
                    data-fm-duplicates="{{ route('duplicates.lookup', ['kind' => 'contact']) }}" />
                <div class="fm-field is-wide">
                    <label for="new_referrer_category" class="bk-label">They are a</label>
                    <select id="new_referrer_category" name="new_referrer_category" class="bk-input">
                        @foreach ($categories as $value => $label)
                            <option value="{{ $value }}" @selected(old('new_referrer_category', 'referral_partner') === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
            <p class="fm-note">Saved to Contacts together with this form.
                <button type="button" class="bk-text-btn" data-referrer-back>Pick a saved contact instead</button></p>
        </div>

        @if ($full)
            <div class="fm-grid" data-referrer-details @unless ($named) hidden @endunless>
                <x-fm.choices name="referral_type" label="Kind of referral" :value="$record?->referral_type?->value ?? ''"
                    :options="['' => 'Same as the contact', ...collect(App\Enums\ReferralType::cases())->mapWithKeys(fn ($t) => [$t->value => $t->label()])->all()]" />
                <x-fm.field name="referral_notes" label="About this referral" type="textarea" wide rows="2" :value="$record?->referral_notes" maxlength="2000" placeholder="What they said, commission agreed for this one" />
            </div>
        @endif
    </div>

    <x-fm.field name="campaign" label="Campaign or offer" wide :value="$record?->campaign" :list="$referral['campaigns']" autocomplete="off" maxlength="100" placeholder="Diwali offer, wedding fair 2026">
        @if ($referral['campaigns']->isNotEmpty())
            <x-fm.chips for="campaign" label="Campaigns you used before" :options="$referral['campaigns']->take(4)->mapWithKeys(fn ($c) => [$c => $c])" />
        @endif
    </x-fm.field>
</div>
