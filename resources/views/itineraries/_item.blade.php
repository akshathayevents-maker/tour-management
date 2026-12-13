{{-- One activity. Expects $item, $first and $last (its place in the day). --}}
@php $time = $item->time ? \Illuminate\Support\Carbon::parse($item->time) : null; @endphp
<li class="it-item">
    <span class="it-time">{{ $time?->format('g:i A') }}</span>
    <div class="bk-pay-main">
        <span class="it-title">{{ $item->title }}</span>
        @if ($item->notes) <span class="desk-context">{{ $item->notes }}</span> @endif
    </div>
    @unless ($first && $last)
        <form method="POST" action="{{ route('itinerary-items.move', $item) }}" class="it-move">
            @csrf
            <button type="submit" name="direction" value="up" data-no-busy aria-label="Move {{ $item->title }} up" @disabled($first)>&uarr;</button>
            <button type="submit" name="direction" value="down" data-no-busy aria-label="Move {{ $item->title }} down" @disabled($last)>&darr;</button>
        </form>
    @endunless
    <details class="bk-fold">
        <summary class="bk-text-btn" aria-label="Edit {{ $item->title }}">Edit</summary>
        <form method="POST" action="{{ route('itinerary-items.update', $item) }}" class="it-form">
            @csrf @method('PATCH')
            <label class="bk-label">What
                <input name="title" value="{{ $item->title }}" required maxlength="255" class="bk-input">
            </label>
            <label class="bk-label">Time (optional)
                <input type="time" name="time" value="{{ $time?->format('H:i') }}" class="bk-input">
            </label>
            <label class="bk-label is-wide">Notes (optional)
                <input name="notes" value="{{ $item->notes }}" maxlength="2000" class="bk-input">
            </label>
            <div class="it-form-end">
                <button type="submit" class="bk-btn is-main is-small">Save</button>
                <button type="submit" form="remove-item-{{ $item->id }}" class="bk-text-btn is-danger">Remove</button>
            </div>
        </form>
        <form method="POST" id="remove-item-{{ $item->id }}" action="{{ route('itinerary-items.destroy', $item) }}" onsubmit="return confirm('Remove this activity?');">
            @csrf @method('DELETE')
        </form>
    </details>
</li>
