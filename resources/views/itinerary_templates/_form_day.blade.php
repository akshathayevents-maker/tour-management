{{-- One day in the template form. Expects $d (its key in the form), $day (notes, items) and $number. --}}
<section class="tpl-day" data-tpl-day aria-label="Day {{ $number }}">
    <input type="hidden" name="days[{{ $d }}][day_number]" value="{{ $number }}" data-tpl-number>
    <div class="tpl-head">
        <b data-tpl-label>Day {{ $number }}</b>
        <input name="days[{{ $d }}][notes]" value="{{ $day['notes'] ?? '' }}" maxlength="2000" autocomplete="off" aria-label="Note for the day" placeholder="Note for the day, e.g. Travel day" class="bk-input">
        <span class="it-move">
            <button type="button" data-tpl-move="-1" aria-label="Move day up">&uarr;</button>
            <button type="button" data-tpl-move="1" aria-label="Move day down">&darr;</button>
        </span>
        <button type="button" class="bk-text-btn is-danger" data-tpl-remove>Remove day</button>
    </div>
    @foreach ($errors->get("days.{$d}.notes") as $message) <p class="fm-error">{{ $message }}</p> @endforeach
    <div data-tpl-items>
        @foreach ((array) ($day['items'] ?? []) as $i => $item)
            @include('itinerary_templates._form_item', ['item' => (array) $item])
        @endforeach
    </div>
    <button type="button" class="bk-text-btn" data-tpl-add-item>+ Add activity</button>
</section>
