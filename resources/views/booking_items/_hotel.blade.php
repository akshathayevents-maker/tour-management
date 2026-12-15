{{-- Another hotel for the same stay. Expects $item and $hotels (active hotels, those at the destination first). --}}
@php
    $retry = (int) old('hotel_item') === $item->id;
    $choices = $hotels->where('id', '!=', $item->supplier_id);
    $dates = $item->start_at?->format('j M').($item->end_at && ! $item->end_at->isSameDay($item->start_at) ? ' to '.$item->end_at->format('j M Y') : $item->start_at?->format(' Y'));
@endphp

<details class="bk-fold" name="item-{{ $item->id }}" @if ($retry) open @endif>
    <summary class="bk-btn is-small {{ $item->supplier && ! $item->conflict_overridden_at ? '' : 'is-main' }}">{{ $item->supplier ? 'Change hotel' : 'Choose hotel' }}</summary>
    @if ($item->totalPaidToSupplier() > 0)
        <p class="fm-warn">You already paid {{ $item->supplier?->name ?? 'this hotel' }} {{ number_format($item->totalPaidToSupplier(), 2) }}. Cancel this service and add a new one, so the payment stays with the right hotel.</p>
    @elseif ($choices->isEmpty())
        <p class="fm-warn">You have no other hotel saved. <a href="{{ route('suppliers.create') }}">Add a hotel</a></p>
    @else
        <form method="POST" action="{{ route('booking-items.hotel', $item) }}" class="bk-form"
              data-supplier-suggestions data-suggestions-url="{{ route('bookings.supplier-suggestions', \App\Models\Booking::keyFor($item->booking_id)) }}"
              data-exclude-item-id="{{ $item->id }}" data-current-supplier="{{ $item->supplier_id }}">
            @csrf
            @method('PATCH')
            <input type="hidden" name="hotel_item" value="{{ $item->id }}">
            <input type="hidden" name="category" value="hotel">
            <input type="hidden" name="start_at" value="{{ $item->start_at?->toDateString() }}">
            <input type="hidden" name="end_at" value="{{ $item->end_at?->toDateString() }}">
            <label class="bk-label is-wide">New hotel{{ $item->start_at ? " for {$dates}" : '' }}
                <select name="supplier_id" required data-supplier-select data-blank="Choose a hotel" class="bk-input">
                    <option value="">Choose a hotel</option>
                    @foreach ($choices as $hotel)
                        <option value="{{ $hotel->id }}" @selected($retry && (int) old('supplier_id') === $hotel->id)>{{ $hotel->name }}{{ $hotel->operating_location ? " · {$hotel->operating_location}" : '' }}</option>
                    @endforeach
                </select>
            </label>
            <label class="bk-label">Their cost (optional)
                <input type="number" step="0.01" min="0" name="cost" value="{{ $retry ? old('cost') : '' }}" class="bk-input">
            </label>
            @include('bookings._supplier_check')
            @if ($item->supplier && $item->start_at)
                <label class="bk-tick is-span"><input type="checkbox" name="old_not_available" value="1" @checked($retry && old('old_not_available'))> {{ $item->supplier->name }} is sold out then. Remember it for other bookings.</label>
            @endif
            @if ($retry) @foreach (['supplier_id', 'cost'] as $field) @error($field) <p class="fm-error is-span">{{ $message }}</p> @enderror @endforeach @endif
            <div class="bk-form-end">
                <button type="submit" class="bk-btn is-main">{{ $item->supplier ? 'Change hotel' : 'Save hotel' }}</button>
                <p class="desk-context" data-suggestion-status role="status"></p>
                @if ($item->supplier) <p class="fm-note">The service goes back to Pending{{ $item->confirmation_number ? " and {$item->confirmation_number} is removed" : '' }}. The customer's price stays.</p> @endif
            </div>
        </form>
    @endif
</details>
