{{-- Pick an existing customer, or type a new one's name and phone right here. --}}
@props(['customers', 'customer' => null])
@php
    $adding = ! $customer && ($customers['total'] === 0 || filled(old('new_customer_name')) || filled(old('new_customer_phone')));
    $selected = $customer ? app(App\Services\FormSuggestionService::class)->customerItem($customer) : null;
@endphp

<div data-fm-customer @if ($adding) data-adding @endif>
    <div data-customer-existing @if ($adding) hidden @endif>
        <x-fm.picker name="customer_id" label="Find the customer" :url="route('customers.lookup')" :initial="$customers" :selected="$selected"
            placeholder="Name or phone number" noun="customer" list-title="Newest customers" empty-text="No customers yet.">
            <button type="button" class="bk-btn fm-new" data-customer-new>+ New customer</button>
        </x-fm.picker>
    </div>

    <div data-customer-fields @unless ($adding) hidden @endunless>
        <div class="fm-grid">
            <x-fm.field name="new_customer_name" label="New customer's name" autocomplete="off" maxlength="255" placeholder="Full name" data-fm-needed="1" />
            <x-fm.field name="new_customer_phone" label="Their phone number" type="tel" inputmode="tel" autocomplete="off" maxlength="30" data-fm-needed="1"
                data-fm-duplicates="{{ route('duplicates.lookup', ['kind' => 'customer']) }}" />
        </div>
        @if ($customers['total'] > 0)
            <p class="fm-note">New customer: saved together with this form.
                <button type="button" class="bk-text-btn" data-customer-back>Already saved? Pick them from your list</button></p>
        @else
            <p class="fm-note">This will be your first customer. They are saved together with this form.</p>
        @endif
    </div>
</div>
