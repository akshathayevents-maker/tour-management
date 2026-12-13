{{-- One activity in the template form. Expects $d and $i (its keys in the form) and $item (title, time, notes). --}}
@php
    $field = "days[{$d}][items][{$i}]";
    $key = "days.{$d}.items.{$i}";
@endphp
<div class="tpl-item" data-tpl-item>
    <div class="fm-field">
        <input name="{{ $field }}[title]" value="{{ $item['title'] ?? '' }}" maxlength="255" autocomplete="off" aria-label="Activity" aria-describedby="{{ $field }}[title]-error" placeholder="Activity" class="bk-input" data-tpl-title @if ($errors->has("{$key}.title")) aria-invalid="true" @endif>
        <p class="fm-error" id="{{ $field }}[title]-error" data-fm-error="{{ $field }}[title]" @unless ($errors->has("{$key}.title")) hidden @endunless>{{ $errors->first("{$key}.title") }}</p>
    </div>
    <div class="fm-field">
        <input type="time" name="{{ $field }}[time]" value="{{ $item['time'] ?? '' }}" aria-label="Time" aria-describedby="{{ $field }}[time]-error" class="bk-input" @if ($errors->has("{$key}.time")) aria-invalid="true" @endif>
        <p class="fm-error" id="{{ $field }}[time]-error" data-fm-error="{{ $field }}[time]" @unless ($errors->has("{$key}.time")) hidden @endunless>{{ $errors->first("{$key}.time") }}</p>
    </div>
    <div class="fm-field">
        <input name="{{ $field }}[notes]" value="{{ $item['notes'] ?? '' }}" maxlength="2000" autocomplete="off" aria-label="Note" placeholder="Note" class="bk-input">
        @foreach ($errors->get("{$key}.notes") as $message) <p class="fm-error">{{ $message }}</p> @endforeach
    </div>
    <span class="it-move">
        <button type="button" data-tpl-move="-1" aria-label="Move activity up">&uarr;</button>
        <button type="button" data-tpl-move="1" aria-label="Move activity down">&darr;</button>
        <button type="button" data-tpl-remove aria-label="Remove activity">&times;</button>
    </span>
</div>
