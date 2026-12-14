{{-- One place in the itinerary builder. Expects $s (its key in the form), $segment, $number and $templates. --}}
@php
    $field = "segments[{$s}]";
    $key = "segments.{$s}";
@endphp
<section class="tpl-day bld-stop" data-bld-stop aria-label="Place {{ $number }}">
    <div class="bld-head">
        <b data-bld-label>Place {{ $number }}</b>
        <span class="it-move">
            <button type="button" data-bld-move="-1" aria-label="Move place up">&uarr;</button>
            <button type="button" data-bld-move="1" aria-label="Move place down">&darr;</button>
        </span>
        <button type="button" class="bk-text-btn is-danger" data-bld-remove>Remove</button>
    </div>
    <div class="bld-fields">
        <div class="fm-field">
            <label class="bk-label">Destination<span class="fm-req" aria-hidden="true"> *</span>
                <input name="{{ $field }}[destination]" value="{{ $segment['destination'] ?? '' }}" required maxlength="255" autocomplete="off" placeholder="e.g. Ooty" aria-describedby="{{ $field }}[destination]-error" class="bk-input" data-bld-place @if ($errors->has("{$key}.destination")) aria-invalid="true" @endif>
            </label>
            <p class="fm-error" id="{{ $field }}[destination]-error" data-fm-error="{{ $field }}[destination]" @unless ($errors->has("{$key}.destination")) hidden @endunless>{{ $errors->first("{$key}.destination") }}</p>
        </div>
        <div class="fm-field">
            <label class="bk-label">Days<span class="fm-req" aria-hidden="true"> *</span>
                <input type="number" name="{{ $field }}[days]" value="{{ $segment['days'] ?? 1 }}" required min="1" max="60" inputmode="numeric" aria-describedby="{{ $field }}[days]-error" class="bk-input" data-bld-days @if ($errors->has("{$key}.days")) aria-invalid="true" @endif>
            </label>
            <p class="fm-error" id="{{ $field }}[days]-error" data-fm-error="{{ $field }}[days]" @unless ($errors->has("{$key}.days")) hidden @endunless>{{ $errors->first("{$key}.days") }}</p>
        </div>
        <div class="fm-field">
            <label class="bk-label">Template (optional)
                <select name="{{ $field }}[itinerary_template_id]" class="bk-input" data-bld-template @disabled($templates->isEmpty())>
                    <option value="">{{ $templates->isEmpty() ? 'No templates yet' : 'Start with empty days' }}</option>
                    @foreach ($templates as $template)
                        <option value="{{ $template->id }}" data-days="{{ $template->days_count }}" data-place="{{ $template->destination }}" @selected((string) ($segment['itinerary_template_id'] ?? '') === (string) $template->id)>{{ $template->destination }}: {{ $template->name }} ({{ $template->days_count }} {{ Str::plural('day', $template->days_count) }})</option>
                    @endforeach
                </select>
            </label>
            @foreach ($errors->get("{$key}.itinerary_template_id") as $message) <p class="fm-error">{{ $message }}</p> @endforeach
            <p class="fm-note" data-bld-fit hidden></p>
        </div>
    </div>
</section>
