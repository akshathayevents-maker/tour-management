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
                    <x-fm.field name="upi_id" label="UPI ID for payments (optional)" wide :value="$company->upi_id" autocomplete="off" autocapitalize="off" maxlength="100" placeholder="e.g. smoketravels@okhdfcbank">
                        <p class="fm-note">Customers get a QR code to scan and pay, with the amount filled in: on their trip page, invoices and payment reminders. Money goes straight to this UPI ID.</p>
                    </x-fm.field>
                    <x-fm.field name="address" label="Address" type="textarea" wide :value="$company->address" autocomplete="street-address" maxlength="500" placeholder="Street, city, PIN code" />
                    <div class="fm-field is-wide"><p class="fm-note">Shown on quotations, vouchers, trip pages, invoices and receipts. Anything left empty is left out.</p></div>
                </div>
            </x-fm.panel>

            <x-slot:side>
                <x-fm.panel tone="is-invoices" icon="bookings" title="GST on invoices" optional>
                    <div class="fm-grid">
                        <x-fm.field name="gstin" label="Your GST number" :value="$company->gstin" autocomplete="off" autocapitalize="characters" maxlength="20" placeholder="33ABCDE1234F1Z5" />
                        <x-fm.state :value="$company->state_code" label="Your state" empty="From GST number" />
                        <x-fm.field name="default_tax_rate" label="Usual tax %" type="number" inputmode="decimal" step="0.01" min="0" max="100" :value="$company->default_tax_rate" placeholder="e.g. 5">
                            <p class="fm-note">Filled in on new invoices. Staff can change it.</p>
                        </x-fm.field>
                        <x-fm.field name="sac_code" label="SAC code" inputmode="numeric" :value="$company->sac_code" maxlength="8" placeholder="{{ \App\Support\Gst::TOUR_OPERATOR_SAC }}">
                            <p class="fm-note">{{ \App\Support\Gst::TOUR_OPERATOR_SAC }} is tour operator services.</p>
                        </x-fm.field>
                        <div class="fm-field is-wide"><p class="fm-note">With a GST number, invoices show CGST and SGST for customers in your state and IGST for other states. Without one, invoices show one plain tax line.</p></div>
                    </div>
                </x-fm.panel>

                <x-fm.panel tone="is-neutral" icon="checklist" title="Trip files (ID proofs, tickets)" optional>
                    <div class="fm-grid">
                        @php $keep = old('document_retention_days', $company->document_retention_days); @endphp
                        <div class="fm-field is-wide">
                            <label for="document_retention_days" class="bk-label">Delete them automatically</label>
                            <select id="document_retention_days" name="document_retention_days" class="bk-input">
                                <option value="">Never: keep until someone removes them</option>
                                @foreach (\App\Models\TripDocument::RETENTION_CHOICES as $days)
                                    <option value="{{ $days }}" @selected((string) $keep === (string) $days)>{{ $days }} days after the trip ends</option>
                                @endforeach
                            </select>
                            <x-fm.error name="document_retention_days" />
                            <p class="fm-note">ID proofs carry people's personal details. Keeping them only as long as you need them protects your customers. Files are stored encrypted either way.</p>
                        </div>
                    </div>
                </x-fm.panel>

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
