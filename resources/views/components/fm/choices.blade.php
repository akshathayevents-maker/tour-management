{{-- A short fixed list shown in full: one tap instead of open, scroll, pick. `options` is value => label. --}}
@props(['name', 'label', 'options', 'value' => null, 'required' => false])
@php $current = old($name, $value); @endphp

<fieldset class="fm-field is-wide" aria-describedby="{{ $name }}-error">
    <legend class="bk-label">{{ $label }}@if ($required)<span class="fm-req" aria-hidden="true"> *</span>@endif</legend>
    <div class="fm-chips">
        @foreach ($options as $option => $text)
            <label class="fm-chip"><input type="radio" name="{{ $name }}" value="{{ $option }}" @checked((string) $current === (string) $option) @required($required)>{{ $text }}</label>
        @endforeach
    </div>
    <x-fm.error :name="$name" />
</fieldset>
