{{-- One labelled input (or textarea). Anything in the slot sits under it: chips, hints. --}}
@props(['name', 'label', 'type' => 'text', 'value' => null, 'required' => false, 'wide' => false, 'list' => null, 'rows' => 3])
@php $current = old($name, $value); @endphp

<div @class(['fm-field', 'is-wide' => $wide])>
    <label for="{{ $name }}" class="bk-label">{{ $label }}@if ($required)<span class="fm-req" aria-hidden="true"> *</span>@endif</label>
    @if ($type === 'textarea')
        <textarea id="{{ $name }}" name="{{ $name }}" rows="{{ $rows }}" aria-describedby="{{ $name }}-error" @if ($errors->has($name)) aria-invalid="true" @endif {{ $attributes->class('bk-input fm-area') }}>{{ $current }}</textarea>
    @else
        <input id="{{ $name }}" name="{{ $name }}" type="{{ $type }}" value="{{ $current }}" aria-describedby="{{ $name }}-error" @required($required)
            @if ($list?->isNotEmpty()) list="{{ $name }}-list" @endif @if ($errors->has($name)) aria-invalid="true" @endif {{ $attributes->class('bk-input') }}>
        @if ($list?->isNotEmpty())
            <datalist id="{{ $name }}-list">@foreach ($list as $option)<option value="{{ $option }}"></option>@endforeach</datalist>
        @endif
    @endif
    <x-fm.error :name="$name" />
    {{ $slot }}
</div>
