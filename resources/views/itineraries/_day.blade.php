{{-- One day of the plan. Expects $day (items loaded) and $trip. --}}
@php
    // Days rarely get their own date, so count from the day the trip starts.
    $date = $day->date ?? $trip->start_date?->copy()->addDays($day->day_number - 1);
    $isToday = $date?->isToday() ?? false;
@endphp
<article class="it-day {{ $isToday ? 'is-now' : '' }}" id="day-{{ $day->id }}">
    <div class="it-date">
        <b>Day {{ $day->day_number }}</b>
        @if ($date) <span>{{ $date->format('D j M') }}</span> @endif
        @if ($isToday) <span class="it-today">Today</span> @endif
    </div>
    <div class="it-body">
        @if ($day->notes) <p class="it-notes">{{ $day->notes }}</p> @endif
        @if ($day->items->isEmpty())
            <p class="desk-context">Nothing planned for this day.</p>
        @else
            <ul>
                @foreach ($day->items as $item)
                    @include('itineraries._item', ['first' => $loop->first, 'last' => $loop->last])
                @endforeach
            </ul>
        @endif

        <div class="it-actions">
            <details class="bk-fold" @if (session('adding_to_day') === $day->id) open @endif>
                <summary class="bk-text-btn">+ Add activity</summary>
                <form method="POST" action="{{ route('itinerary-items.store', $day) }}" class="it-form" autocomplete="off">
                    @csrf
                    <label class="bk-label">What
                        <input name="title" required maxlength="255" placeholder="e.g. Boat ride on the lake" class="bk-input" @if (session('adding_to_day') === $day->id) autofocus @endif>
                    </label>
                    <label class="bk-label">Time (optional)
                        <input type="time" name="time" class="bk-input">
                    </label>
                    <label class="bk-label is-wide">Notes (optional)
                        <input name="notes" maxlength="2000" class="bk-input">
                    </label>
                    <button type="submit" class="bk-btn is-main is-small">Add activity</button>
                </form>
            </details>
            <details class="bk-fold">
                <summary class="bk-text-btn" aria-label="Edit day {{ $day->day_number }}">Edit day</summary>
                <form method="POST" action="{{ route('itinerary-days.update', $day) }}" class="it-form">
                    @csrf @method('PATCH')
                    <input type="hidden" name="day_number" value="{{ $day->day_number }}">
                    <label class="bk-label">Note for the day
                        <input name="notes" value="{{ $day->notes }}" maxlength="5000" class="bk-input">
                    </label>
                    <label class="bk-label">Date (optional)
                        <input type="date" name="date" value="{{ $day->date?->format('Y-m-d') }}" class="bk-input">
                    </label>
                    <div class="it-form-end">
                        <button type="submit" class="bk-btn is-main is-small">Save day</button>
                        <button type="submit" form="remove-day-{{ $day->id }}" class="bk-text-btn is-danger">Remove day</button>
                    </div>
                </form>
                <form method="POST" id="remove-day-{{ $day->id }}" action="{{ route('itinerary-days.destroy', $day) }}" onsubmit="return confirm('Remove this day and its activities?');">
                    @csrf @method('DELETE')
                </form>
            </details>
        </div>
    </div>
</article>
