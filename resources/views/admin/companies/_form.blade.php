{{-- The new and edit pages of a company. $company is set when editing. --}}
@php $company ??= null; @endphp

    <x-fm.form :title="$company ? 'Edit company' : 'Add company'" :action="$company ? route('admin.companies.update', $company) : route('admin.companies.store')" :method="$company ? 'PUT' : null"
        :back="route('admin.companies.index')" back-label="All companies" :submit="$company ? 'Save changes' : 'Create company'"
        :summary="['name' => 'Name', 'phone' => 'Phone', 'email' => 'Email']">
        <x-slot:intro>{{ $company ? "Changing {$company->name}'s details." : 'Only the name is required. Next, add a user who will run it.' }}</x-slot:intro>

        <x-fm.cols>
        <x-fm.panel tone="is-opportunities" icon="services" title="The company">
            <div class="fm-grid">
                <x-fm.field name="name" label="Company name" wide required :value="$company?->name" :autofocus="! $company" autocomplete="off" autocapitalize="words" maxlength="255" placeholder="As customers should see it">
                    <p class="fm-note">Printed at the top of every quotation, invoice and receipt.</p>
                </x-fm.field>
            </div>
        </x-fm.panel>

        <x-slot:side>
        <x-fm.panel class="is-grow" tone="is-bookings" icon="people" title="How customers reach them" optional>
            <div class="fm-grid">
                <x-fm.field name="phone" label="Phone" type="tel" inputmode="tel" :value="$company?->phone" autocomplete="off" maxlength="30" placeholder="With country code" />
                <x-fm.field name="email" label="Email" type="email" inputmode="email" :value="$company?->email" autocomplete="off" autocapitalize="off" maxlength="255" />
                <x-fm.field name="address" label="Address" type="textarea" wide :value="$company?->address" autocomplete="off" maxlength="500" />
                <div class="fm-field is-wide"><p class="fm-note">Shown on printed documents. Customers also use the phone number to reply to a shared quotation on WhatsApp. The company's admin can change these too.</p></div>
            </div>
        </x-fm.panel>
        </x-slot:side>
        </x-fm.cols>
    </x-fm.form>
