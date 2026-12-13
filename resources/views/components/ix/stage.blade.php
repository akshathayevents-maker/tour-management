{{-- One coloured tile in a stage strip. Doubles as a filter when it has an href. --}}
@props(['label', 'count', 'hue' => 'slate', 'href' => null, 'active' => false, 'note' => null])

<{{ $href ? 'a' : 'div' }} @if ($href) href="{{ $href }}" @endif @if ($active) aria-current="true" @endif
    {{ $attributes->merge(['class' => 'ix-stage hue-'.$hue]) }}>
    <span class="ix-stage-label">{{ $label }}</span>
    <span class="ix-stage-count">{{ is_numeric($count) ? number_format($count) : $count }}</span>
    @if ($note) <span class="ix-stage-note">{{ $note }}</span> @endif
</{{ $href ? 'a' : 'div' }}>
