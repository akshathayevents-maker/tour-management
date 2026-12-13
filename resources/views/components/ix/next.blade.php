{{-- When someone is next due to be contacted. --}}
@props(['followUp' => null, 'none' => 'Nothing planned', 'reason' => true])

@if (! $followUp)
    <span class="ix-tag is-blank">{{ $none }}</span>
@elseif ($followUp->isOverdue())
    <span class="ix-tag hue-red">{{ $followUp->due_at->diffForHumans(null, true) }} late</span>
@elseif ($followUp->due_at->isToday())
    <span class="ix-tag hue-amber">Today</span>
@else
    <span class="ix-tag hue-blue">{{ $followUp->due_at->format('j M') }}</span>
@endif
@if ($reason && $followUp?->reason)
    <span class="desk-context">{{ $followUp->reason }}</span>
@endif
