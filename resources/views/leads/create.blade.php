@extends('layouts.app')

@section('title', 'New lead')

@php
    $months = collect(range(0, 17))->mapWithKeys(function (int $ahead) {
        $month = now()->startOfMonth()->addMonths($ahead);

        return [$month->format('Y-m-d') => $month];
    });
@endphp

@section('content')
    <x-fm.form title="New lead" :action="route('leads.store')" :back="route('leads.index')" back-label="All leads"
        submit="Create lead" :another="route('leads.store', ['then' => 'another'])"
        :summary="['name' => 'Name', 'phone' => 'Phone', 'source' => 'Source', 'destination' => 'Destination', 'travel_month' => 'Travel month', 'travellers_count' => 'Travellers', 'budget' => 'Budget', 'follow_up_on' => 'Reminder']">
        <x-slot:intro>Name, phone and source are enough to save. Add the rest while you talk, or later.</x-slot:intro>

        <x-fm.cols>
        <x-fm.panel tone="is-bookings" icon="people" title="Who is asking">
            <div class="fm-grid">
                <x-fm.field name="name" label="Name" required autofocus autocomplete="off" autocapitalize="words" maxlength="255" enterkeyhint="next" placeholder="Full name" />
                <x-fm.field name="phone" label="Phone" type="tel" inputmode="tel" required autocomplete="off" maxlength="30" placeholder="Number they called from"
                    data-fm-duplicates="{{ route('duplicates.lookup', ['kind' => 'lead']) }}" />
                <x-fm.choices name="source" label="How did they find you?" required :value="request('source')"
                    :options="collect(App\Enums\LeadSource::cases())->mapWithKeys(fn ($source) => [$source->value => $source->label()])" />
            </div>
        </x-fm.panel>

        <x-fm.panel tone="is-opportunities" icon="departures" title="Where and when" optional>
            <div class="fm-grid">
                <x-fm.field name="destination" label="Destination" wide :list="$destinations" autocomplete="off" maxlength="255" placeholder="Where do they want to go?">
                    @if ($destinations->isNotEmpty())
                        <x-fm.chips for="destination" label="Your popular destinations" :options="$destinations->take(6)->mapWithKeys(fn ($place) => [$place => $place])" />
                    @endif
                </x-fm.field>
                <div class="fm-field is-wide">
                    <label for="travel_month" class="bk-label">Travel month</label>
                    <select id="travel_month" name="travel_month" class="bk-input" aria-describedby="travel_month-error">
                        <option value="">Not decided</option>
                        @foreach ($months as $value => $month)
                            <option value="{{ $value }}" @selected(old('travel_month') === $value)>{{ $month->format('F Y') }}</option>
                        @endforeach
                    </select>
                    <x-fm.error name="travel_month" />
                    <x-fm.chips for="travel_month" label="Next six months" :options="$months->take(6)->map(fn ($month) => $month->format('M'))" />
                </div>
            </div>
        </x-fm.panel>

        <x-slot:side>
        <x-fm.panel tone="is-invoices" icon="payments" title="Group and budget" optional>
            <div class="fm-grid">
                <x-fm.stepper name="travellers_count" label="Travellers" :min="1" :max="100" />
                <x-fm.budget people="travellers_count" />
            </div>
        </x-fm.panel>

        <x-fm.panel class="is-grow" tone="is-activity" icon="activity" title="What happens next" optional>
            <div class="fm-grid">
                <x-fm.remind />
                @if ($staff->count() > 1)
                    <div class="fm-field is-wide">
                        <label for="owner_id" class="bk-label">Looked after by</label>
                        <select id="owner_id" name="owner_id" class="bk-input" aria-describedby="owner_id-error">
                            @foreach ($staff as $person)
                                <option value="{{ $person->id }}" @selected((string) old('owner_id', auth()->id()) === (string) $person->id)>{{ $person->name }}{{ $person->id === auth()->id() ? ' (you)' : '' }}</option>
                            @endforeach
                            <option value="" @selected(session()->hasOldInput() && blank(old('owner_id')))>Nobody yet</option>
                        </select>
                        <x-fm.error name="owner_id" />
                    </div>
                @endif
                <x-fm.field name="notes" label="Notes" type="textarea" wide maxlength="5000" placeholder="Occasion, preferences, best time to call" />
            </div>
        </x-fm.panel>
        </x-slot:side>
        </x-fm.cols>
    </x-fm.form>
@endsection
