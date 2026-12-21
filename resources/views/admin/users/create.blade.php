@extends('layouts.app')

@section('title', 'Add user')

@section('content')
@php $platform = auth()->user()->isSuperAdmin(); @endphp

    <x-fm.form title="Add user" :action="route('admin.users.store')" :back="route('admin.users.index')" back-label="All users"
        submit="Send invite" saving="Sending…" :summary="['name' => 'Name', 'email' => 'Email', ...($platform ? ['company_id' => 'Company', 'role' => 'Role'] : [])]">
        <x-slot:intro>They get an email with a link to choose their own password. You never set or see it.</x-slot:intro>

        <x-fm.cols>
        <x-fm.panel tone="is-bookings" icon="people" title="Who they are">
            <div class="fm-grid">
                <x-fm.field name="name" label="Full name" wide required autofocus autocomplete="off" autocapitalize="words" maxlength="255" enterkeyhint="next" />
                <x-fm.field name="email" label="Email" type="email" inputmode="email" wide required autocomplete="off" autocapitalize="off" maxlength="255" placeholder="They sign in with this">
                    <p class="fm-note">Check the spelling. The invite goes here and works for 3 days.</p>
                </x-fm.field>
            </div>
        </x-fm.panel>

        <x-slot:side>
        <x-fm.panel class="is-grow" tone="is-opportunities" icon="checklist" title="What they can do">
            <div class="fm-grid">
                @if ($platform)
                    <div class="fm-field is-wide">
                        <label for="company_id" class="bk-label">Company<span class="fm-req" aria-hidden="true"> *</span></label>
                        <select id="company_id" name="company_id" required class="bk-input" aria-describedby="company_id-error" @if ($errors->has('company_id')) aria-invalid="true" @endif>
                            <option value="">Choose a company</option>
                            @foreach ($companies as $company)
                                <option value="{{ $company->id }}" @selected((int) old('company_id', \App\Models\Company::idFromKey(request('company'))) === $company->id)>{{ $company->name }}{{ $company->is_active ? '' : ' (inactive)' }}</option>
                            @endforeach
                        </select>
                        <x-fm.error name="company_id" />
                    </div>
                    <x-fm.choices name="role" label="Role" value="company_admin" required :options="['company_admin' => 'Company admin', 'company_user' => 'Company user']" />
                @else
                    <input type="hidden" name="role" value="company_user">
                @endif
                <div class="fm-field is-wide">
                    @if ($platform)
                        <p class="fm-note"><b>Company admin</b> does all the daily work and also adds or deactivates users.</p>
                        <p class="fm-note"><b>Company user</b> does all the daily work but cannot manage users.</p>
                    @else
                        <p class="fm-note">They can work with your leads, customers, trips, bookings and payments. They cannot add or deactivate users.</p>
                    @endif
                </div>
            </div>
        </x-fm.panel>
        </x-slot:side>
        </x-fm.cols>
    </x-fm.form>
@endsection
