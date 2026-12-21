{{-- People on a trip. Expects $trip with travellers loaded. Used on the trip and booking pages. --}}
@inject('travellerService', 'App\Services\TravellerService')
@php
    $people = $trip->travellers;
    $expected = $trip->travellers_count;
    $known = $travellerService->known($trip);
    $customerListed = $people->contains(fn ($person) => mb_strtolower($person->name) === mb_strtolower($trip->customer->name));
    $sub = match (true) {
        $people->isEmpty() => $expected ? "Names needed for {$expected} ".Str::plural('person', $expected) : 'Names for vouchers, tickets and hotels',
        $expected === null, $expected === $people->count() => $people->count().' '.Str::plural('person', $people->count()),
        $people->count() < $expected => "{$people->count()} of {$expected} names added",
        default => "{$people->count()} names, but the trip is set to {$expected}",
    };
@endphp

<section class="dash-panel is-departures bk-sec" id="travellers" aria-labelledby="travellers-title">
    <x-dash.panel-head id="travellers-title" icon="people" :step="$step ?? null" title="Traveller names" tag="Optional" :sub="$sub" />

    @if ($people->isEmpty())
        <p class="dash-none">Nobody added yet.</p>
    @else
        <ul class="trav-list">
            @foreach ($people as $person)
                @php
                    $editing = old('traveller_form') === (string) $person->id;
                    $value = fn (string $field, mixed $saved) => $editing ? old($field) : $saved;
                    $problem = $person->documentProblem($trip);
                    $facts = collect([
                        $person->ageLabel($trip->start_date),
                        $person->phone,
                        $person->nationality,
                        $person->id_type ? trim($person->id_type->label().' '.$person->maskedId()) : null,
                    ])->filter();
                @endphp
                <li class="trav">
                    <div class="bk-pay-main">
                        <span class="desk-title">{{ $person->name }} @if ($person->is_lead) <span class="ix-tag hue-navy">Lead</span> @endif</span>
                        <span class="desk-context">{{ $facts->join(' · ') ?: 'Only the name so far' }}</span>
                        @if ($person->notes) <span class="desk-context">{{ $person->notes }}</span> @endif
                        @if ($problem) <span class="trav-problem">{{ $problem }}</span> @endif
                    </div>
                    <details class="bk-fold" name="traveller" @if ($editing) open @endif>
                        <summary class="bk-btn is-small" aria-label="Edit {{ $person->name }}">{{ $facts->isEmpty() ? 'Add details' : 'Edit' }}</summary>
                        <form method="POST" action="{{ route('travellers.update', $person) }}" class="bk-form" autocomplete="off">
                            @csrf @method('PATCH')
                            <input type="hidden" name="traveller_form" value="{{ $person->id }}">
                            <label class="bk-label">Name, as on their ID
                                <input name="name" value="{{ $value('name', $person->name) }}" required maxlength="255" class="bk-input">
                            </label>
                            <label class="bk-label">Date of birth
                                <input type="date" name="date_of_birth" value="{{ $value('date_of_birth', $person->date_of_birth?->format('Y-m-d')) }}" max="{{ now()->format('Y-m-d') }}" class="bk-input">
                            </label>
                            <label class="bk-label">Phone
                                <input type="tel" inputmode="tel" name="phone" value="{{ $value('phone', $person->phone) }}" maxlength="30" class="bk-input">
                            </label>
                            <label class="bk-label">ID document
                                <select name="id_type" class="bk-input">
                                    <option value="">None yet</option>
                                    @foreach (\App\Enums\IdDocumentType::cases() as $type)
                                        <option value="{{ $type->value }}" @selected($value('id_type', $person->id_type?->value) === $type->value)>{{ $type->label() }}</option>
                                    @endforeach
                                </select>
                            </label>
                            <label class="bk-label">ID number
                                <input name="id_number" value="{{ $person->id_number }}" maxlength="50" autocapitalize="characters" spellcheck="false" class="bk-input">
                            </label>
                            <label class="bk-label">ID expires on
                                <input type="date" name="id_expires_on" value="{{ $value('id_expires_on', $person->id_expires_on?->format('Y-m-d')) }}" class="bk-input">
                            </label>
                            <label class="bk-label">Nationality
                                <input name="nationality" value="{{ $value('nationality', $person->nationality) }}" maxlength="60" class="bk-input">
                            </label>
                            <label class="bk-label is-span">Meals, medical or room notes
                                <input name="notes" value="{{ $value('notes', $person->notes) }}" maxlength="500" class="bk-input">
                            </label>
                            @if ($editing) @foreach ($errors->all() as $message) <p class="fm-error is-span">{{ $message }}</p> @endforeach @endif
                            @unless ($person->is_lead)
                                <label class="trav-check"><input type="checkbox" name="is_lead" value="1"> Make lead traveller (their name comes first on vouchers)</label>
                            @endunless
                            <div class="bk-form-end">
                                <button type="submit" class="bk-btn is-main">Save details</button>
                                <button type="submit" form="remove-traveller-{{ $person->id }}" class="bk-text-btn is-danger">Remove from trip</button>
                            </div>
                        </form>
                        <form method="POST" id="remove-traveller-{{ $person->id }}" action="{{ route('travellers.destroy', $person) }}" data-confirm="{{ "Remove {$person->name} and their details from this trip?" }}">
                            @csrf @method('DELETE')
                        </form>
                    </details>
                </li>
            @endforeach
        </ul>
    @endif

    <div class="bk-foot trav-add">
        @if ($known->isNotEmpty())
            <form method="POST" action="{{ route('travellers.copy', $trip) }}">
                @csrf
                <p class="bk-label">Travelled with this customer before</p>
                <div class="fm-chips">
                    @foreach ($known as $person)
                        <button type="submit" name="copy_from" value="{{ $person->id }}" class="fm-chip" data-no-busy>+ {{ $person->name }}</button>
                    @endforeach
                </div>
            </form>
        @endif
        <details class="bk-fold" @error('names') open @enderror>
        <summary class="bk-btn {{ $people->isEmpty() ? 'is-main' : '' }}">+ Add names</summary>
        <form method="POST" action="{{ route('travellers.store', $trip) }}" class="trav-names">
            @csrf
            <label class="bk-label">Add names, one per line
                <textarea name="names" rows="{{ $people->isEmpty() ? 3 : 2 }}" maxlength="5000" required class="bk-input">{{ old('names', $people->isEmpty() && ! $customerListed ? $trip->customer->name : '') }}</textarea>
            </label>
            @error('names') <p class="fm-error">{{ $message }}</p> @enderror
            <button type="submit" class="bk-btn is-main">Add to trip</button>
        </form>
        </details>
    </div>
</section>
