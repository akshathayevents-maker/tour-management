{{-- Indian state for GST. Left empty, it is read from the GST number. --}}
@props(['name' => 'state_code', 'label' => 'State', 'value' => null, 'wide' => false, 'empty' => 'Not chosen'])
@php $current = old($name, $value); @endphp

<div @class(['fm-field', 'is-wide' => $wide])>
    <label for="{{ $name }}" class="bk-label">{{ $label }}</label>
    <select id="{{ $name }}" name="{{ $name }}" aria-describedby="{{ $name }}-error" @if ($errors->has($name)) aria-invalid="true" @endif {{ $attributes->class('bk-input') }}>
        <option value="">{{ $empty }}</option>
        @foreach (\App\Support\Gst::STATES as $code => $state)
            <option value="{{ $code }}" @selected($current === $code)>{{ $state }}</option>
        @endforeach
    </select>
    <x-fm.error :name="$name" />
    {{ $slot }}
</div>
