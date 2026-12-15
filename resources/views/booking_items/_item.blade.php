{{-- Expects $item (BookingItem with supplier loaded), $locked (bool), and
     the trip's $destination plus $matchingSuppliers / $otherSuppliers /
     $unspecifiedSuppliers (pre-grouped once in BookingController::show —
     never re-queried per item). --}}
@php
    $locked = $locked ?? false;
    $matchingSuppliers = $matchingSuppliers ?? collect();
    $otherSuppliers = $otherSuppliers ?? collect();
    $unspecifiedSuppliers = $unspecifiedSuppliers ?? collect();
@endphp
@php
    $cancelled = $item->status === \App\Enums\BookingItemStatus::Cancelled;
    $otherStatuses = collect(\App\Enums\BookingItemStatus::cases())->reject(fn ($s) => $s === $item->status);
@endphp
<article class="bk-item {{ $cancelled ? 'is-void' : '' }}">
    <div class="bk-item-top">
        <span class="work-kind is-cat-{{ $item->category?->value ?? 'other' }}">{{ $item->category?->label() ?? 'Service' }}</span>
        <div class="bk-pay-main">
            <span class="desk-title">{{ $item->description }}</span>
            <span class="desk-context">
                {{ $item->supplier?->name ?? $item->supplier_name_snapshot ?? 'No supplier yet' }}
                &middot;
                @if ($item->start_at)
                    {{ $item->start_at->format('j M Y') }}@if ($item->end_at && ! $item->end_at->isSameDay($item->start_at)) &ndash; {{ $item->end_at->format('j M Y') }}@endif
                @else
                    No dates yet
                @endif
                @if ($item->confirmation_number) &middot; Ref: {{ $item->confirmation_number }} @endif
            </span>
            @if ($item->voucher_note) <span class="desk-context">On voucher: {{ $item->voucher_note }}</span> @endif
            @if ($item->conflict_overridden_at && ! $cancelled && $item->status !== \App\Enums\BookingItemStatus::Confirmed) <span class="desk-context is-open">{{ $item->conflict_override_reason }}</span> @endif
            @if ($item->notes) <span class="desk-context">{{ $item->notes }}</span> @endif
        </div>
        <b class="bk-amount">{{ $item->sell_price !== null ? number_format($item->sell_price, 2) : 'Not priced' }}</b>
        <x-status-badge :color="$item->status->badgeColor()" :label="$item->status->label()" />
    </div>

    @if (! $locked && ! $cancelled)
        <div class="bk-item-actions">
            @if ($item->supplier)
                @php
                    $isConfirmedItem = $item->status === \App\Enums\BookingItemStatus::Confirmed;
                    $retry = (int) old('asked_item') === $item->id;
                @endphp
                <details class="bk-fold" name="item-{{ $item->id }}" id="item-{{ $item->id }}-ask" @if ($retry) open @endif>
                    <summary class="bk-btn is-small {{ $item->status === \App\Enums\BookingItemStatus::Pending ? 'is-main' : '' }}">{{ $isConfirmedItem ? 'Recheck on WhatsApp' : 'Ask on WhatsApp' }}</summary>
                    <form method="POST" action="{{ route('booking-items.ask-supplier', $item) }}" target="_blank" data-no-busy data-share-form class="ask-form">
                        @csrf
                        <input type="hidden" name="asked_item" value="{{ $item->id }}">
                        <label class="bk-label">WhatsApp number of {{ $item->supplier->name }}
                            <input name="supplier_phone" type="tel" inputmode="tel" required maxlength="30" value="{{ $retry ? old('supplier_phone') : ($item->supplier->whatsapp ?: $item->supplier->phone) }}" class="bk-input">
                        </label>
                        @if ($retry && $errors->has('supplier_phone')) <p class="fm-error">{{ $errors->first('supplier_phone') }}</p> @endif
                        <label class="bk-label">Message
                            <textarea name="supplier_message" rows="17" required maxlength="1500" class="bk-input share-message">{{ $retry ? old('supplier_message') : \App\Support\WhatsApp::supplierMessage($item, $booking) }}</textarea>
                        </label>
                        @unless ($item->start_at) <p class="fm-warn">This service has no date yet. Add it with Edit, or type it in the message.</p> @endunless
                        <div class="bk-form-end">
                            <button type="submit" class="bk-btn is-main">Open WhatsApp</button>
                            <p class="fm-note">You press send there. Numbers without a country code use +{{ config('services.whatsapp.dial_code') }}.{{ $item->status === \App\Enums\BookingItemStatus::Pending ? ' The service is marked Requested.' : '' }}</p>
                        </div>
                    </form>
                </details>
            @endif
            @includeWhen($item->category === \App\Enums\QuotationLineCategory::Hotel, 'booking_items._hotel')
            <details class="bk-fold" name="item-{{ $item->id }}" id="item-{{ $item->id }}-edit">
                <summary class="bk-btn is-small">Edit</summary>
                <form method="POST" action="{{ route('booking-items.update', $item) }}" class="bk-form"
                      data-supplier-suggestions data-suggestions-url="{{ route('bookings.supplier-suggestions', \App\Models\Booking::keyFor($item->booking_id)) }}"
                      data-exclude-item-id="{{ $item->id }}">
                    @csrf
                    @method('PATCH')
                    <label class="bk-label is-wide">Service
                        <input name="description" value="{{ $item->description }}" required class="bk-input">
                    </label>
                    <label class="bk-label">Category
                        <select name="category" data-suggestion-trigger class="bk-input">
                            <option value="">Optional</option>
                            @foreach (\App\Enums\QuotationLineCategory::cases() as $category)
                                <option value="{{ $category->value }}" @selected($item->category === $category)>{{ $category->label() }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="bk-label">Start date
                        <input type="date" name="start_at" value="{{ $item->start_at?->toDateString() }}" data-suggestion-trigger class="bk-input">
                    </label>
                    <label class="bk-label">End date
                        <input type="date" name="end_at" value="{{ $item->end_at?->toDateString() }}" data-suggestion-trigger class="bk-input">
                    </label>
                    <label class="bk-label">Supplier
                    <select name="supplier_id" data-supplier-select class="bk-input">
                        <option value="">Supplier (optional)</option>
                        @if ($matchingSuppliers->isNotEmpty())
                            <optgroup label="Matches {{ $destination }}">
                                @foreach ($matchingSuppliers as $supplier)
                                    <option value="{{ $supplier->id }}" @selected($item->supplier_id === $supplier->id)>{{ $supplier->name }}</option>
                                @endforeach
                            </optgroup>
                        @endif
                        @if ($otherSuppliers->isNotEmpty())
                            <optgroup label="Other locations">
                                @foreach ($otherSuppliers as $supplier)
                                    <option value="{{ $supplier->id }}" @selected($item->supplier_id === $supplier->id)>{{ $supplier->name }} &middot; {{ $supplier->operating_location }}</option>
                                @endforeach
                            </optgroup>
                        @endif
                        @if ($unspecifiedSuppliers->isNotEmpty())
                            <optgroup label="Location not specified">
                                @foreach ($unspecifiedSuppliers as $supplier)
                                    <option value="{{ $supplier->id }}" @selected($item->supplier_id === $supplier->id)>{{ $supplier->name }}</option>
                                @endforeach
                            </optgroup>
                        @endif
                        @if ($matchingSuppliers->isEmpty() && $otherSuppliers->isEmpty() && $unspecifiedSuppliers->isEmpty())
                            <option value="" disabled>No active suppliers yet</option>
                        @endif
                    </select>
                    </label>
                    @include('bookings._supplier_check')
                    <label class="bk-label">Selling price
                        <input type="number" step="0.01" min="0" name="sell_price" value="{{ $item->sell_price }}" class="bk-input">
                    </label>
                    <label class="bk-label">Supplier cost
                        <input type="number" step="0.01" min="0" name="cost" value="{{ $item->cost }}" class="bk-input">
                    </label>
                    <label class="bk-label">Confirmation number
                        <input name="confirmation_number" value="{{ $item->confirmation_number }}" class="bk-input">
                    </label>
                    <label class="bk-label is-span">Note for the customer, printed on the voucher
                        <input name="voucher_note" value="{{ $item->voucher_note }}" maxlength="500" placeholder="e.g. Pickup at 6:30 AM from the hotel lobby" class="bk-input">
                    </label>
                    <label class="bk-label is-span">Staff notes, never shown to the customer
                        <input name="notes" value="{{ $item->notes }}" class="bk-input">
                    </label>
                    <div class="bk-form-end">
                        <button type="submit" class="bk-btn is-main">Save changes</button>
                        <p class="desk-context" data-suggestion-status role="status"></p>
                    </div>
                </form>
            </details>
            <details class="bk-fold" name="item-{{ $item->id }}">
                <summary class="bk-btn is-small">Change status</summary>
                <div class="bk-statuses">
                    @foreach ($otherStatuses as $status)
                        @php $isCancel = $status === \App\Enums\BookingItemStatus::Cancelled; @endphp
                        <form method="POST" action="{{ route('booking-items.status', $item) }}"
                              @if ($isCancel) data-confirm="Cancel this service?" @endif>
                            @csrf
                            @method('PATCH')
                            <input type="hidden" name="status" value="{{ $status->value }}">
                            <button type="submit" class="bk-btn is-small {{ $isCancel ? 'is-danger' : '' }}">{{ $isCancel ? 'Cancel service' : 'Mark '.strtolower($status->label()) }}</button>
                        </form>
                    @endforeach
                </div>
            </details>
        </div>
    @endif
</article>
