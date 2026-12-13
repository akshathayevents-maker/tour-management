{{-- Start and end date, plus "how many nights" which works out the end date. --}}
@props(['start' => null, 'end' => null])

<div class="fm-dates is-wide" data-fm-dates>
    <x-fm.field name="start_date" label="Leaves on" type="date" :value="$start?->format('Y-m-d')" />
    <x-fm.field name="end_date" label="Returns on" type="date" :value="$end?->format('Y-m-d')" />
    <div class="is-wide">
        <p class="fm-sub" id="fm-nights">Or pick the number of nights</p>
        <div class="fm-chips" role="group" aria-labelledby="fm-nights">
            @foreach ([1, 2, 3, 4, 5, 6, 7, 10, 14] as $nights)
                <button type="button" class="fm-chip" data-fm-nights="{{ $nights }}" aria-pressed="false">{{ $nights }}</button>
            @endforeach
        </div>
        <p class="fm-note" data-fm-dates-note aria-live="polite" hidden></p>
    </div>
</div>
