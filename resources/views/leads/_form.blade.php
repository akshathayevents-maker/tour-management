{{-- The new and edit pages of a lead. $lead is set when editing; otherwise $staff is needed. --}}
@php
    $lead ??= null;
    $chosenMonth = $lead?->travel_month?->format('Y-m-01');
    // A month that has passed stays on the list, so saving does not clear it.
    $months = collect(range(0, 17))->map(fn (int $ahead) => now()->startOfMonth()->addMonths($ahead))
        ->when($lead?->travel_month, fn ($months, $month) => $months->push($month->copy()->startOfMonth()))
        ->keyBy(fn ($month) => $month->format('Y-m-d'))->sortKeys();
@endphp

    <x-fm.form :title="$lead ? 'Edit lead' : 'New lead'" :action="$lead ? route('leads.update', $lead) : route('leads.store')" :method="$lead ? 'PUT' : null"
        :back="$lead ? route('leads.show', $lead) : route('leads.index')" :back-label="$lead ? 'Back to lead' : 'All leads'"
        :submit="$lead ? 'Save changes' : 'Create lead'" :another="$lead ? null : route('leads.store', ['then' => 'another'])"
        :summary="['status' => 'Status', 'name' => 'Name', 'phone' => 'Phone', 'source' => 'Source', 'destination' => 'Destination', 'travel_month' => 'Travel month', 'travellers_count' => 'Travellers', 'budget' => 'Budget', 'follow_up_on' => 'Reminder']">
        <x-slot:intro>{{ $lead ? "Changing {$lead->name}'s details." : 'Name, phone and source are enough to save. Add the rest while you talk, or later.' }}</x-slot:intro>

        <x-fm.cols>
        <x-fm.panel tone="is-bookings" icon="people" title="Who is asking">
            <div class="fm-grid">
                <x-fm.field name="name" label="Name" required :value="$lead?->name" :autofocus="! $lead" autocomplete="off" autocapitalize="words" maxlength="255" enterkeyhint="next" placeholder="Full name" />
                <x-fm.field name="phone" label="Phone" type="tel" inputmode="tel" required :value="$lead?->phone" autocomplete="off" maxlength="30" placeholder="Number they called from"
                    data-fm-duplicates="{{ route('duplicates.lookup', ['kind' => 'lead', 'except' => $lead?->getRouteKey()]) }}" />
                <x-fm.choices name="source" label="How did they find you?" required :value="$lead?->source->value ?? request('source')"
                    :options="collect(App\Enums\LeadSource::cases())->mapWithKeys(fn ($source) => [$source->value => $source->label()])" />
            </div>
        </x-fm.panel>

        <x-fm.panel tone="is-opportunities" icon="departures" title="Where and when" optional>
            <div class="fm-grid">
                <x-fm.field name="destination" label="Destination" wide :value="$lead?->destination" :list="$destinations" autocomplete="off" maxlength="255" placeholder="Where do they want to go?">
                    @if ($destinations->isNotEmpty())
                        <x-fm.chips for="destination" label="Your popular destinations" :options="$destinations->take(6)->mapWithKeys(fn ($place) => [$place => $place])" />
                    @endif
                </x-fm.field>
                <div class="fm-field is-wide">
                    <label for="travel_month" class="bk-label">Travel month</label>
                    <select id="travel_month" name="travel_month" class="bk-input" aria-describedby="travel_month-error">
                        <option value="">Not decided</option>
                        @foreach ($months as $value => $month)
                            <option value="{{ $value }}" @selected(old('travel_month', $chosenMonth) === $value)>{{ $month->format('F Y') }}</option>
                        @endforeach
                    </select>
                    <x-fm.error name="travel_month" />
                    <x-fm.chips for="travel_month" label="Next six months" :options="$months->filter(fn ($month) => $month->gte(now()->startOfMonth()))->take(6)->map(fn ($month) => $month->format('M'))" />
                </div>
            </div>
        </x-fm.panel>

        <x-fm.panel tone="is-departures" icon="people" title="Who referred them" sub="Carried over when this lead becomes an enquiry" optional>
            <x-fm.referral :referral="$referral" :record="$lead" :full="false" />
        </x-fm.panel>

        <x-slot:side>
        <x-fm.panel tone="is-invoices" icon="payments" title="Group and budget" optional>
            <div class="fm-grid">
                <x-fm.stepper name="travellers_count" label="Travellers" :min="1" :max="100" :value="$lead?->travellers_count" />
                <x-fm.budget people="travellers_count" :value="$lead?->budget" />
            </div>
        </x-fm.panel>

        <x-fm.panel class="is-grow" tone="is-activity" icon="activity" :title="$lead ? 'Where it stands' : 'What happens next'" :optional="! $lead">
            <div class="fm-grid">
                @if ($lead)
                    <x-fm.choices name="status" label="Status" required :value="$lead->status->value"
                        :options="collect(App\Enums\LeadStatus::cases())->mapWithKeys(fn ($status) => [$status->value => $status->label()])" />
                    <div class="is-wide" data-fm-when="status" data-show="lost" data-need="lost" @unless (in_array(old('status', $lead->status->value), ['lost'], true)) hidden @endunless>
                        <x-fm.field name="lost_reason" label="Why it was lost" :value="$lead->lost_reason" type="textarea" maxlength="2000" placeholder="Price, dates, chose another agency" />
                    </div>
                @else
                    <x-fm.remind />
                @endif
                @if (! $lead && $staff->count() > 1)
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
                <x-fm.field name="notes" label="Notes" type="textarea" wide :value="$lead?->notes" maxlength="5000" placeholder="Occasion, preferences, best time to call" />
            </div>
        </x-fm.panel>
        </x-slot:side>
        </x-fm.cols>
    </x-fm.form>
