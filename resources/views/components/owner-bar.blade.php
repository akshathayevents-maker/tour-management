{{-- Who looks after this record, and handing it over. Hidden for a company of one. --}}
@props(['record', 'type'])
@inject('ownership', 'App\Services\OwnershipService')
@php
    $staff = $ownership->staff();
    $owner = $record->owner;
    $isMine = $owner?->id === auth()->id();
    $url = route('owners.update', ['type' => $type, 'key' => $record->getRouteKey()]);
@endphp

@if ($staff->count() > 1 || ($owner && ! $owner->is_active))
    <div {{ $attributes->class('dash bk dash-embed owner-bar') }}>
        <p class="owner-who">
            @if ($owner) <x-avatar :name="$owner->name" size="sm" /> @endif
            <span>
                @if ($owner)
                    Looked after by <b>{{ $isMine ? 'you' : $owner->name }}</b>
                    @unless ($owner->is_active) <span class="ix-tag hue-red">No longer active</span> @endunless
                @else
                    <b>Nobody looks after this yet</b>
                @endif
            </span>
        </p>
        <div class="owner-actions">
            @unless ($isMine)
                <form method="POST" action="{{ $url }}">
                    @csrf @method('PATCH')
                    <input type="hidden" name="owner_id" value="{{ auth()->id() }}">
                    <button type="submit" class="bk-btn is-small {{ $owner ? '' : 'is-main' }}">I'll take it</button>
                </form>
            @endunless
            <details class="bk-fold" @if ($errors->has('owner_id')) open @endif>
                <summary class="bk-btn is-small">{{ $owner ? 'Hand over' : 'Give to someone' }}</summary>
                <form method="POST" action="{{ $url }}" class="owner-form">
                    @csrf @method('PATCH')
                    <label class="bk-label">Who looks after it now?
                        <select name="owner_id" class="bk-input">
                            @foreach ($staff->where('id', '!=', $owner?->id) as $person)
                                <option value="{{ $person->id }}">{{ $person->name }}{{ $person->id === auth()->id() ? ' (you)' : '' }}</option>
                            @endforeach
                            @if ($owner) <option value="">Nobody for now</option> @endif
                        </select>
                    </label>
                    <button type="submit" class="bk-btn is-main">Save</button>
                </form>
            </details>
        </div>
    </div>
@endif
