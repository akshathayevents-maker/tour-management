{{-- The rides a customer can ask for, any number of them. `value` is a collection of TransportNeed. --}}
@props(['value' => null])
@php $chosen = (array) old('transport_needs', collect($value)->map->value->all()); @endphp

<input type="hidden" name="transport_needs[]" value="">
<div class="fm-chips">
    @foreach (App\Enums\TransportNeed::cases() as $need)
        <label class="fm-chip"><input type="checkbox" name="transport_needs[]" value="{{ $need->value }}" @checked(in_array($need->value, $chosen, true))>{{ $need->label() }}</label>
    @endforeach
</div>
<x-fm.error name="transport_needs" />
