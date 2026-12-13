{{-- Tap a chip to fill the field above it. `options` is value => label. --}}
@props(['for', 'options', 'label'])

<div class="fm-chips" role="group" aria-label="{{ $label }}">
    @foreach ($options as $value => $text)
        <button type="button" class="fm-chip" data-fm-fill="{{ $for }}" data-value="{{ $value }}" aria-pressed="false">{{ $text }}</button>
    @endforeach
</div>
