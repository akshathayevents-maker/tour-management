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
        <a href="{{ route('suppliers.create') }}" target="_blank" rel="noopener" class="bk-text-btn">+ Add a hotel</a>
    </div>
    <x-fm.error name="hotel_ids" />
    @error('hotel_ids.*') <p class="fm-error">{{ $message }}</p> @enderror
</fieldset>
