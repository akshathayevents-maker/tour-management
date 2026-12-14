{{-- Start and end date, plus "how many nights" which works out the end date. $nights is a length to suggest before any date is known. --}}
@props(['start' => null, 'end' => null, 'nights' => null])

<div class="fm-dates is-wide" data-fm-dates @if ($nights) data-nights="{{ $nights }}" @endif>
    <x-fm.field name="start_date" label="Leaves on" type="date" :value="$start?->format('Y-m-d')" />
    <x-fm.field name="end_date" label="Returns on" type="date" :value="$end?->format('Y-m-d')" />
    <div class="is-wide">
        <p class="fm-sub" id="fm-nights">Or pick the number of nights</p>
        <div class="fm-chips" role="group" aria-labelledby="fm-nights">
            @foreach ([1, 2, 3, 4, 5, 6, 7, 10, 14] as $count)
                <button type="button" class="fm-chip" data-fm-nights="{{ $count }}" aria-pressed="false">{{ $count }}</button>
            @endforeach
        </div>
        <p class="fm-note" data-fm-dates-note aria-live="polite" hidden></p>
    </div>
</div>
