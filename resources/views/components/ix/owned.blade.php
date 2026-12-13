{{-- Who looks after a listed record. Hidden for a company of one. --}}
@props(['record', 'staff'])

@if ($staff->count() > 1)
    <span {{ $attributes->class(['ix-owned', 'is-none' => ! $record->owner]) }}>{{ $record->owner ? ($record->owner->id === auth()->id() ? 'You' : $record->owner->name) : 'Nobody yet' }}<span class="sr-only"> {{ $record->owner?->id === auth()->id() ? 'look' : 'looks' }} after this</span></span>
@endif
