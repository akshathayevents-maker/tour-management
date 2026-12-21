{{-- "Looked after by" filter for list pages. Hidden for a company of one. --}}
@props(['staff', 'none' => 'Nobody yet'])
@php
    $current = (string) request('owner');
    $others = $staff->where('id', '!=', auth()->id());
    // Links from elsewhere may name someone who has since left.
    $currentId = \App\Models\User::idFromKey($current);
    $left = $currentId && ! $staff->contains('id', $currentId) ? \App\Models\User::find($currentId) : null;
    $isMe = $current === 'me' || $currentId === auth()->id();
@endphp

@if ($staff->count() > 1 || $left)
    <label class="bk-label">Looked after by
        <select name="owner" class="bk-input" data-auto-submit>
            <option value="">Everyone</option>
            <option value="me" @selected($isMe)>Me</option>
            @foreach ($others as $person)
                <option value="{{ $person->getRouteKey() }}" @selected($currentId === $person->id)>{{ $person->name }}</option>
            @endforeach
            @if ($left) <option value="{{ $left->getRouteKey() }}" selected>{{ $left->name }} (inactive)</option> @endif
            <option value="none" @selected($current === 'none')>{{ $none }}</option>
        </select>
    </label>
@endif
