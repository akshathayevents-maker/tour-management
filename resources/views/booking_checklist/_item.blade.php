{{-- Expects $item (BookingChecklistItem) --}}
<div class="bk-check {{ $item->isDone() ? 'is-done' : '' }}">
    <span class="bk-check-box" aria-hidden="true">{{ $item->isDone() ? '✓' : '' }}</span>
    <div class="bk-pay-main">
        <span class="bk-check-label">{{ $item->label }}</span>
        @if ($item->isDone())
            <span class="desk-context">Done {{ $item->done_at->format('j M') }}{{ $item->doneBy ? ' · '.$item->doneBy->name : '' }}</span>
        @endif
    </div>
    @unless ($item->isDone())
        <form method="POST" action="{{ route('booking-checklist-items.complete', $item) }}">
            @csrf
            @method('PATCH')
            <button type="submit" class="bk-text-btn" aria-label="Mark {{ $item->label }} as done">Mark done</button>
        </form>
        <form method="POST" action="{{ route('booking-checklist-items.destroy', $item) }}">
            @csrf
            @method('DELETE')
            <button type="submit" class="bk-text-btn is-quiet" aria-label="Remove {{ $item->label }}, not needed for this trip" title="Not needed for this trip">Remove</button>
        </form>
    @endunless
</div>
