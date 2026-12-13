{{-- Inputs for marking a supplier not available, shared by the supplier page and the pop-up. Optional: $starts, $ends (Y-m-d). --}}
@php
    $starts = $starts ?? null;
    $ends = $ends ?? null;
@endphp
<label class="bk-label">Date
    <input type="date" name="starts_on" value="{{ old('starts_on', $starts) }}" required class="bk-input">
</label>
<label class="bk-label">Last day (optional)
    <input type="date" name="ends_on" value="{{ old('ends_on', $ends === $starts ? null : $ends) }}" class="bk-input">
</label>
<div class="na-reason">
    <label class="bk-label">What did they say? (optional)
        <input name="reason" value="{{ old('reason') }}" maxlength="255" placeholder="e.g. Sold out, try after 27 Dec" class="bk-input">
    </label>
    <div class="fm-chips" data-na-reasons hidden>
        @foreach (['Sold out', 'No vehicle free', 'On leave', 'Closed'] as $reason)
            <button type="button" class="fm-chip" data-na-reason="{{ $reason }}">{{ $reason }}</button>
        @endforeach
    </div>
</div>
