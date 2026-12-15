{{-- The new and edit pages of an enquiry. $enquiry is set when editing; otherwise $customers and $customer are needed. --}}
@php
    $enquiry ??= null;
    $pick = fn (string ...$values) => collect($values)->mapWithKeys(fn ($value) => [$value => $value]);
    // A month that has passed stays on the list, so saving does not clear it.
    $months = collect(range(0, 17))->map(fn (int $ahead) => now()->startOfMonth()->addMonths($ahead))
        ->when($enquiry?->travel_month, fn ($months, $month) => $months->push($month->copy()->startOfMonth()))
        ->keyBy(fn ($month) => $month->format('Y-m-d'))->sortKeys();
@endphp

    <x-fm.form :title="$enquiry ? 'Edit enquiry' : 'New enquiry'" :action="$enquiry ? route('enquiries.update', $enquiry) : route('enquiries.store')" :method="$enquiry ? 'PUT' : null"
        :back="$enquiry ? route('enquiries.show', $enquiry) : route('enquiries.index')" :back-label="$enquiry ? 'Back to enquiry' : 'All enquiries'" :submit="$enquiry ? 'Save changes' : 'Create enquiry'"
        :summary="[...($enquiry ? ['status' => 'Status'] : ['customer_id' => 'Customer']), 'destination' => 'Destination', 'dates' => 'Dates', 'people' => 'Travellers', 'rooms' => 'Rooms', 'budget' => 'Budget', 'hotel_ids' => 'Hotels', 'hotel_category' => 'Hotel type', 'meal_plan' => 'Meals', 'follow_up_on' => 'Reminder']">
        <x-slot:intro>{{ $enquiry ? "Changing what {$enquiry->customer->name} asked for." : 'Customer and destination are enough to save. New customers can be added right here.' }}</x-slot:intro>

        <x-fm.cols>
        <x-fm.panel tone="is-bookings" icon="people" title="Customer">
            @if ($enquiry)
                <div class="fm-picked">
                    <div class="fm-picked-text">
                        <p class="fm-picked-title">{{ $enquiry->customer->name }}</p>
                        <p class="fm-picked-meta">{{ $enquiry->customer->phone }}</p>
                    </div>
                    <a href="{{ route('customers.show', $enquiry->customer) }}" class="bk-btn is-small">Open customer</a>
                </div>
            @else
                <x-fm.customer :customers="$customers" :customer="$customer" />
            @endif
        </x-fm.panel>

        <x-fm.panel tone="is-opportunities" icon="departures" title="Destination and dates">
            <div class="fm-grid">
                <x-fm.field name="destination" label="Destination" wide required :value="$enquiry?->destination" :list="$destinations" autocomplete="off" maxlength="255" placeholder="Where do they want to go?">
                    @if ($destinations->isNotEmpty())
                        <x-fm.chips for="destination" label="Your popular destinations" :options="$destinations->take(6)->mapWithKeys(fn ($place) => [$place => $place])" />
                    @endif
                </x-fm.field>
                <x-fm.dates :start="$enquiry?->start_date" :end="$enquiry?->end_date" />
                @if ($enquiry)
                    <div class="fm-field is-wide">
                        <label for="travel_month" class="bk-label">Only the month is known</label>
                        <select id="travel_month" name="travel_month" class="bk-input" aria-describedby="travel_month-error">
                            <option value="">Not decided</option>
                            @foreach ($months as $value => $month)
                                <option value="{{ $value }}" @selected(old('travel_month', $enquiry->travel_month?->format('Y-m-01')) === $value)>{{ $month->format('F Y') }}</option>
                            @endforeach
                        </select>
                        <x-fm.error name="travel_month" />
                        <p class="fm-note">Used until you fill in the exact dates.</p>
                    </div>
                @endif
            </div>
        </x-fm.panel>

        <x-fm.panel tone="is-money" icon="payments" title="Group, rooms and budget" optional>
            <div class="fm-grid is-three">
                <div class="is-wide">
                    <p class="fm-sub">Who is travelling</p>
                    {{-- Hidden rather than a checkbox: the buttons below are the control. --}}
                    <input type="hidden" name="is_group" value="{{ old('is_group', (int) ($enquiry?->is_group ?? false)) ? 1 : 0 }}" data-off="0">
                    <div class="fm-chips" role="group" aria-label="Who is travelling">
                        @foreach (['Solo' => [1, 0], 'Couple' => [2, 0], 'Family of 3' => [2, 1], 'Family of 4' => [2, 2]] as $label => [$adults, $children])
                            <button type="button" class="fm-chip" data-fm-set='@json(['is_group' => 0, 'adults' => $adults, 'children' => $children])' aria-pressed="false">{{ $label }}</button>
                        @endforeach
                        <button type="button" class="fm-chip" data-fm-set='@json(['is_group' => 1])' aria-pressed="false">Group</button>
                    </div>
                </div>
                <div class="is-wide" data-fm-when="is_group" data-show="1" @unless (old('is_group', $enquiry?->is_group)) hidden @endunless>
                    <p class="fm-sub">How big is the group? Pick one or type the exact number below.</p>
                    <div class="fm-chips" role="group" aria-label="Group size">
                        @foreach ([10, 15, 20, 25, 30, 40, 50] as $size)
                            <button type="button" class="fm-chip" data-fm-set='@json(['adults' => $size])' aria-pressed="false">{{ $size }}</button>
                        @endforeach
                    </div>
                </div>
                <x-fm.stepper name="adults" label="Adults" :max="200" :value="$enquiry?->adults" />
                <x-fm.stepper name="children" label="Children" :max="200" :value="$enquiry?->children" />
                <x-fm.stepper name="rooms" label="Rooms" :min="1" :max="200" :value="$enquiry?->rooms" />
                <div class="is-wide"><x-fm.budget people="adults,children" :value="$enquiry?->budget" /></div>
            </div>
        </x-fm.panel>

        <x-slot:side>
        <x-fm.panel tone="is-invoices" icon="services" title="Stay, food and transport" optional>
            <div class="fm-grid">
                <x-fm.hotels :chosen="$hotels" />
                <x-fm.field name="hotel_category" label="Hotel type" :value="$enquiry?->hotel_category" wide autocomplete="off" maxlength="100" placeholder="Pick one below or describe it">
                    <x-fm.chips for="hotel_category" label="Hotel categories" :options="$pick('3 star', '4 star', '5 star', 'Resort', 'Villa', 'Homestay')" />
                </x-fm.field>
                <x-fm.field name="meal_plan" label="Meals" :value="$enquiry?->meal_plan" wide autocomplete="off" maxlength="100" placeholder="Pick one below or describe it">
                    <x-fm.chips for="meal_plan" label="Meal plans" :options="$pick('Room only', 'Breakfast', 'Breakfast and dinner', 'All meals')" />
                </x-fm.field>
                <x-fm.choices name="transport_required" label="Transport" :options="['1' => 'Needed', '0' => 'Not needed', '' => 'Not known']"
                    :value="$enquiry?->transport_required === null ? null : (int) $enquiry->transport_required" />
                <fieldset class="is-wide" data-fm-when="transport_required" data-show="1" @unless ((string) old('transport_required', $enquiry?->transport_required ? '1' : '') === '1') hidden @endunless>
                    <legend class="bk-label">What do they need?</legend>
                    <x-fm.rides :value="$enquiry?->transport_needs" />
                </fieldset>
            </div>
        </x-fm.panel>

        <x-fm.panel class="is-grow" tone="is-activity" icon="activity" :title="$enquiry ? 'Where it stands' : 'What happens next'" :optional="! $enquiry">
            <div class="fm-grid">
                @if ($enquiry)
                    <x-fm.choices name="status" label="Status" required :value="$enquiry->status->value"
                        :options="collect(App\Enums\EnquiryStatus::cases())->mapWithKeys(fn ($status) => [$status->value => $status->label()])" />
                    <div class="is-wide" data-fm-when="status" data-show="lost cancelled" data-need="lost" @unless (in_array(old('status', $enquiry->status->value), ['lost', 'cancelled'], true)) hidden @endunless>
                        <x-fm.field name="lost_reason" label="Why it did not go ahead" :value="$enquiry->lost_reason" type="textarea" maxlength="2000" placeholder="Price, dates, chose another agency" />
                    </div>
                @else
                    <x-fm.remind />
                @endif
                <x-fm.field name="notes" label="Notes" type="textarea" wide :value="$enquiry?->notes" maxlength="5000" placeholder="Special occasions, must-see places, things to avoid" />
            </div>
        </x-fm.panel>
        </x-slot:side>
        </x-fm.cols>
    </x-fm.form>
