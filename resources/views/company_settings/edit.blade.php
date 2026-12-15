@extends('layouts.app')

@section('title', 'Company settings')

@section('content')
    <x-fm.form title="Company settings" :action="route('company-settings.update')" method="PUT" :back="route('dashboard')" back-label="Dashboard" submit="Save settings"
        :summary="['phone' => 'Phone', 'email' => 'Email']">
        <x-slot:intro>What customers see about <strong>{{ $company->name }}</strong>. To change the name, ask the person who set up your account.</x-slot:intro>

        <x-fm.cols>
            <x-fm.panel tone="is-bookings" icon="people" title="How customers reach you">
                <div class="fm-grid">
                    <x-fm.field name="phone" label="Phone" type="tel" inputmode="tel" wide :value="$company->phone" autocomplete="tel" maxlength="30" placeholder="e.g. 98450 12345">
                        <p class="fm-note">Use a number that has WhatsApp: customers' WhatsApp buttons open a chat with it. Without a country code, +{{ config('services.whatsapp.dial_code') }} is used.</p>
                    </x-fm.field>
                    <x-fm.field name="email" label="Email" type="email" inputmode="email" wide :value="$company->email" autocomplete="email" autocapitalize="off" maxlength="255" />
                    <x-fm.field name="address" label="Address" type="textarea" wide :value="$company->address" autocomplete="street-address" maxlength="500" placeholder="Street, city, PIN code" />
                    <div class="fm-field is-wide"><p class="fm-note">Shown on quotations, vouchers, trip pages, invoices and receipts. Anything left empty is left out.</p></div>
                </div>
            </x-fm.panel>

            <x-slot:side>
                <x-fm.panel tone="is-opportunities" icon="checklist" title="Standard quotation terms" optional>
                    <div class="fm-grid">
                        <x-fm.field name="quotation_terms" label="Terms" type="textarea" wide rows="10" :value="$company->quotation_terms" maxlength="5000"
                            placeholder="e.g. Half in advance, balance 14 days before travel. Cancellation within 7 days is not refunded.">
                            <p class="fm-note">Filled in for every new quotation, where staff can still change them. Quotations you already made stay as they are.</p>
                        </x-fm.field>
                    </div>
                </x-fm.panel>
            </x-slot:side>
        </x-fm.cols>
    </x-fm.form>
@endsection
