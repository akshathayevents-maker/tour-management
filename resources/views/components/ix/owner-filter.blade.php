{{-- "Looked after by" filter for list pages. Hidden for a company of one. --}}
@props(['staff', 'none' => 'Nobody yet'])
@php
    $current = (string) request('owner');
    $others = $staff->where('id', '!=', auth()->id());
    // Links from elsewhere may name someone who has since left.
    $left = ctype_digit($current) && ! $staff->contains('id', (int) $current) ? \App\Models\User::find((int) $current) : null;
    $isMe = $current === 'me' || $current === (string) auth()->id();
@endphp

@if ($staff->count() > 1 || $left)
    <label class="bk-label">Looked after by
        <select name="owner" class="bk-input" onchange="this.form.submit()">
            <option value="">Everyone</option>
            <option value="me" @selected($isMe)>Me</option>
            @foreach ($others as $person)
                <option value="{{ $person->id }}" @selected($current === (string) $person->id)>{{ $person->name }}</option>
            @endforeach
            @if ($left) <option value="{{ $left->id }}" selected>{{ $left->name }} (inactive)</option> @endif
            <option value="none" @selected($current === 'none')>{{ $none }}</option>
        </select>
    </label>
@endif
