@props(['name', 'label', 'min' => 0, 'max', 'value' => null])

<div class="fm-field">
    <label for="{{ $name }}" class="bk-label">{{ $label }}</label>
    <div class="fm-step" data-fm-stepper>
        <button type="button" data-step="-1" aria-label="One fewer: {{ $label }}">&minus;</button>
        <input id="{{ $name }}" name="{{ $name }}" type="number" inputmode="numeric" min="{{ $min }}" max="{{ $max }}" step="1" value="{{ old($name, $value) }}" placeholder="–" aria-describedby="{{ $name }}-error" @if ($errors->has($name)) aria-invalid="true" @endif class="bk-input">
        <button type="button" data-step="1" aria-label="One more: {{ $label }}">+</button>
    </div>
    <x-fm.error :name="$name" />
</div>
