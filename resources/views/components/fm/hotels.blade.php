{{--
    The company's hotels at the typed destination, to tick. Anything already
    ticked stays listed when the destination changes. `chosen` is a list of hotel items.
    When booking, `asked` (what the customer wanted) always heads the list, and a
    hotel that is not available is called out so another can be picked.
--}}
@props(['chosen', 'asked' => [], 'label' => 'Your hotels there', 'booking' => false])

<fieldset class="fm-field is-wide" data-fm-hotels data-url="{{ route('hotels.lookup') }}" data-tip="{{ $booking ? 'Tick the one you are booking.' : 'Tick the ones they like.' }}" aria-describedby="hotel_ids-error">
    <legend class="bk-label">{{ $label }}</legend>
    {{-- Sent even when nothing is ticked, so unticking the last one is saved. The script turns it on: without the list, saved hotels are left alone. --}}
    <input type="hidden" name="hotel_ids[]" value="" data-hotels-none disabled>
    <script type="application/json" data-hotels-chosen>@json($chosen)</script>
    <script type="application/json" data-hotels-asked>@json($asked)</script>
    <p class="fm-sub" data-hotels-status aria-live="polite">Fill in the destination to see your hotels there.</p>
    @if ($booking) <p class="fm-warn" data-hotels-warning role="status" hidden></p> @endif
    <div class="fm-options fm-hotels" data-hotels-list hidden></div>
    <div class="fm-hotels-find">
        <input type="search" class="bk-input" data-hotels-search aria-label="Search all your hotels" placeholder="Search all your hotels by name" autocomplete="off">
        <button type="button" class="bk-text-btn" data-hotels-add>+ Add a hotel</button>
    </div>
    {{-- Adds the hotel here, so nothing typed on this form is lost. The fields have no name: they are never sent with the form around them. --}}
    <dialog class="dash ask-dialog hotel-add" data-hotels-dialog data-url="{{ route('hotels.quick') }}" aria-labelledby="hotel-add-title">
        <h2 id="hotel-add-title" class="hotel-add-title">Add a hotel</h2>
        <p class="fm-sub">It is saved to your hotels and ticked here. You stay on this form.</p>
        <label class="bk-label" for="hotel-add-name">Hotel name</label>
        <input id="hotel-add-name" class="bk-input" data-add="name" maxlength="255" autocomplete="off" placeholder="e.g. Sterling Lake View">
        <label class="bk-label" for="hotel-add-place">Place</label>
        <input id="hotel-add-place" class="bk-input" data-add="operating_location" maxlength="255" autocomplete="off" placeholder="e.g. Kodaikanal">
        <label class="bk-label" for="hotel-add-kind">Hotel type <small>(optional)</small></label>
        <select id="hotel-add-kind" class="bk-input" data-add="hotel_category">
            <option value="">Not set</option>
            @foreach (App\Models\Supplier::HOTEL_CATEGORIES as $kind) <option>{{ $kind }}</option> @endforeach
        </select>
        <label class="bk-label" for="hotel-add-phone">Phone <small>(optional)</small></label>
        <input id="hotel-add-phone" class="bk-input" data-add="phone" maxlength="30" inputmode="tel" autocomplete="off">
        <p class="fm-error" data-add-error role="alert" hidden></p>
        <div class="ask-dialog-acts">
            <button type="button" class="bk-btn" data-add-cancel>Go back</button>
            <button type="button" class="bk-btn is-main" data-add-save>Add hotel</button>
        </div>
    </dialog>
    <x-fm.error name="hotel_ids" />
    @error('hotel_ids.*') <p class="fm-error">{{ $message }}</p> @enderror
</fieldset>
