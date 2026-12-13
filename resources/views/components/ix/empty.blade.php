{{-- Empty list. `filtered` separates "nothing matches" from "nothing yet". --}}
@props(['filtered' => false, 'title', 'clear'])

<div class="ix-empty">
    @if ($filtered)
        <p class="ix-empty-title">Nothing matches this view</p>
        <p>Try a different search or filter.</p>
        <a href="{{ $clear }}" class="bk-btn">Clear all</a>
    @else
        <p class="ix-empty-title">{{ $title }}</p>
        {{ $slot }}
    @endif
</div>
