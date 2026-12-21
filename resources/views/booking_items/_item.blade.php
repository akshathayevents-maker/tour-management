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
@php
    $confirmedItem = $item->status === \App\Enums\BookingItemStatus::Confirmed;
    $supplierName = $item->supplier?->name ?? $item->supplier_name_snapshot;
    $priced = $item->sell_price !== null;
    $done = $supplierName && $priced && $confirmedItem;
    $noun = \App\Support\SupplierChoices::noun($item->category);
    $retryQuick = (int) old('quick_item') === $item->id;
    $hotelHelps = ! $locked && ! $cancelled && ! $item->supplier_id && $item->category === \App\Enums\QuotationLineCategory::Transport && ($bookingHotels ?? collect())->count() === 1;
    $answer = match ($item->status) {
        \App\Enums\BookingItemStatus::Confirmed => ['is-ok', 'Confirmed'],
        \App\Enums\BookingItemStatus::Requested => ['is-wait', 'Asked, waiting for yes'],
        \App\Enums\BookingItemStatus::Held => ['is-wait', 'Holding for you'],
        \App\Enums\BookingItemStatus::Cancelled => ['', 'Cancelled'],
        default => ['is-todo', 'Not confirmed yet'],
    };
@endphp
<article class="svc {{ $cancelled ? 'is-void' : ($done ? 'is-done' : '') }}" id="item-{{ $item->id }}">
    <div class="svc-head">
        <span class="svc-icon is-cat-{{ $item->category?->value ?? 'other' }}" aria-hidden="true">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                <path d="{{ match ($item->category?->value) {
                    'hotel' => 'M3 19.5V6m0 9h18m0 4.5V12a3 3 0 0 0-3-3h-7v6M7 11.5a1.75 1.75 0 1 0 0-3.5 1.75 1.75 0 0 0 0 3.5Z',
                    'transport' => 'M5 16.5h14M6.5 16.5V19m11-2.5V19M4 16.5v-4l2-5.5h12l2 5.5v4M4 12.5h16M7.5 14.5h.01m8.99 0h.01',
                    'activity' => 'M4 19.5 9.5 9l4 6 2.5-3.5 4 8H4ZM15.5 7a1.75 1.75 0 1 0 0-3.5 1.75 1.75 0 0 0 0 3.5Z',
                    'food' => 'M7 3.5v17M4.5 3.5V8a2.5 2.5 0 0 0 5 0V3.5M17 20.5v-17c-2 0-3.5 2-3.5 5.5v4H17',
                    default => 'M4 8.5h16v11H4v-11ZM8.5 8.5V6A1.5 1.5 0 0 1 10 4.5h4A1.5 1.5 0 0 1 15.5 6v2.5',
                } }}" />
            </svg>
        </span>
        <div class="svc-title">
            <span class="svc-kind">{{ $item->category?->label() ?? 'Service' }}</span>
            <b>{{ $item->description }}</b>
            <span class="svc-when">
                @if ($item->start_at)
                    {{ $item->start_at->format('D j M') }}@if ($item->end_at && ! $item->end_at->isSameDay($item->start_at)) to {{ $item->end_at->format('D j M Y') }}@endif
                @else
                    No dates yet
                @endif
            </span>
        </div>
        <span class="svc-price {{ $priced ? '' : 'is-todo' }}">{{ $priced ? number_format($item->sell_price, 2) : 'No price yet' }}</span>
    </div>

    @unless ($cancelled)
        <ul class="svc-facts" aria-label="What is known">
            <li class="{{ $supplierName ? 'is-ok' : 'is-todo' }}"><span>Who provides it</span><b>{{ $supplierName ?? 'Not chosen' }}</b></li>
            <li class="{{ $priced ? 'is-ok' : 'is-todo' }}"><span>Customer pays</span><b>{{ $priced ? number_format($item->sell_price, 2) : 'Not set' }}</b></li>
            <li class="{{ $answer[0] }}"><span>Supplier's answer</span><b>{{ $answer[1] }}@if ($item->confirmation_number) · {{ $item->confirmation_number }}@endif</b></li>
        </ul>
    @endunless
    @if ($item->conflict_overridden_at && ! $cancelled && ! $confirmedItem) <p class="svc-note is-warn">{{ $item->conflict_override_reason }}</p> @endif
    @if ($item->voucher_note) <p class="svc-note">On voucher: {{ $item->voucher_note }}</p> @endif
    @if ($item->notes) <p class="svc-note">{{ $item->notes }}</p> @endif
    @if ($cancelled && $item->cancellation_reason) <p class="svc-note">Cancelled: {{ $item->cancellation_reason }}</p> @endif

    @if ($hotelHelps)
        @php $hotel = $bookingHotels->first(); @endphp
        <form method="POST" action="{{ route('booking-items.quick', $item) }}" class="svc-shortcut">
            @csrf
            @method('PATCH')
            <input type="hidden" name="supplier_id" value="{{ $hotel->id }}">
            <input type="hidden" name="status" value="confirmed">
            <p>Is {{ $hotel->name }} arranging the {{ $noun }}?</p>
            <button type="submit" class="bk-btn is-main">Yes, {{ $hotel->name }} arranges it</button>
        </form>
    @endif
    @if (! $locked && ! $cancelled)
        @php
            $quick = fn (string $field, $current) => $retryQuick ? old($field) : $current;
            $owed = $booking->amountRemaining();
            $groups = \App\Support\SupplierChoices::for($item, $allSuppliers ?? collect(), $destination, $bookingHotels ?? collect());
            $chosen = $quick('status', $item->status->value);
            $moneyTyped = $retryQuick && (old('customer_paid') || old('supplier_paid'));
        @endphp
        <div class="bk-item-actions svc-acts">
            <details class="bk-fold svc-fill" name="item-{{ $item->id }}" id="item-{{ $item->id }}-quick" @if ($retryQuick) open @endif>
                <summary class="bk-btn {{ $done || $hotelHelps ? '' : 'is-main' }}">{{ $done ? 'Change details' : ($hotelHelps ? 'No, fill details' : 'Fill details') }}</summary>
                <form method="POST" action="{{ route('booking-items.quick', $item) }}" class="svc-form">
                    @csrf
                    @method('PATCH')
                    <input type="hidden" name="quick_item" value="{{ $item->id }}">
                    <p class="svc-form-hint">Fill only what you know now. Nothing here is required.</p>

                    <label class="svc-field is-wide">
                        <span>Who provides the {{ $noun === 'other' ? 'service' : $noun }}?</span>
                        <select name="supplier_id" class="bk-input">
                            <option value="">Not chosen yet</option>
                            @foreach ($groups as $label => $suppliers)
                                <optgroup label="{{ $label }}">
                                    @foreach ($suppliers as $supplier)
                                        <option value="{{ $supplier->id }}" @selected((int) $quick('supplier_id', $item->supplier_id) === $supplier->id)>{{ $supplier->name }}{{ $supplier->operating_location && ! $supplier->matchesDestination($destination) ? ' · '.$supplier->operating_location : '' }}</option>
                                    @endforeach
                                </optgroup>
                            @endforeach
                        </select>
                        @if (! $groups) <small>No suppliers saved yet. <a href="{{ route('suppliers.create') }}">Add one</a></small> @endif
                    </label>

                    <label class="svc-field">
                        <span>Customer pays</span>
                        <input type="number" step="0.01" min="0" inputmode="decimal" name="sell_price" value="{{ $quick('sell_price', $item->sell_price) }}" placeholder="0.00" class="bk-input">
                    </label>
                    <label class="svc-field">
                        <span>You pay the supplier</span>
                        <input type="number" step="0.01" min="0" inputmode="decimal" name="cost" value="{{ $quick('cost', $item->cost) }}" placeholder="0.00" class="bk-input">
                    </label>

                    <fieldset class="svc-field is-wide">
                        <legend>Has the supplier said yes?</legend>
                        <div class="svc-choices">
                            @foreach (['pending' => 'Not asked yet', 'requested' => 'Asked, waiting', 'confirmed' => 'Yes, confirmed'] as $value => $label)
                                <label class="bk-pill"><input type="radio" name="status" value="{{ $value }}" @checked($chosen === $value || ($value === 'requested' && $chosen === 'held'))> {{ $label }}</label>
                            @endforeach
                        </div>
                    </fieldset>
                    <label class="svc-field">
                        <span>Their booking number <small>(if they gave one)</small></span>
                        <input name="confirmation_number" value="{{ $quick('confirmation_number', $item->confirmation_number) }}" maxlength="100" class="bk-input">
                    </label>

                    <details class="svc-money is-wide" @if ($moneyTyped) open @endif>
                        <summary>+ Money paid today</summary>
                        <div class="svc-money-grid">
                            <label class="svc-field">
                                <span>Customer gave you</span>
                                <input type="number" step="0.01" min="0.01" inputmode="decimal" name="customer_paid" value="{{ $retryQuick ? old('customer_paid') : '' }}" placeholder="{{ $owed > 0 ? number_format($owed, 2, '.', '').' still due' : '0.00' }}" class="bk-input">
                            </label>
                            <label class="svc-field">
                                <span>You paid the supplier</span>
                                <input type="number" step="0.01" min="0.01" inputmode="decimal" name="supplier_paid" value="{{ $retryQuick ? old('supplier_paid') : '' }}" placeholder="0.00" class="bk-input">
                            </label>
                            <label class="svc-field">
                                <span>Paid by</span>
                                <select name="paid_method" class="bk-input">
                                    <option value="">Choose</option>
                                    @foreach (\App\Enums\PaymentMethod::cases() as $method)
                                        <option value="{{ $method->value }}" @selected($retryQuick && old('paid_method') === $method->value)>{{ $method->label() }}</option>
                                    @endforeach
                                </select>
                            </label>
                        </div>
                    </details>

                    @if ($retryQuick && $errors->any())
                        <div class="svc-errors is-wide" role="alert">@foreach ($errors->all() as $error) <p class="fm-error">{{ $error }}</p> @endforeach</div>
                    @endif
                    <div class="svc-form-end is-wide">
                        <button type="submit" class="bk-btn is-main is-big">Save</button>
                    </div>
                </form>
            </details>
            @if ($item->supplier && ! $confirmedItem)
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
            <details class="bk-fold svc-more" name="item-{{ $item->id }}" @if ((int) old('hotel_item') === $item->id) open @endif>
                <summary class="bk-btn is-quiet">More ▾</summary>
                <div class="svc-more-body">
            @includeWhen($item->category === \App\Enums\QuotationLineCategory::Hotel, 'booking_items._hotel')
            <details class="bk-fold" id="item-{{ $item->id }}-edit">
                <summary class="bk-btn is-small">Edit name, dates and notes</summary>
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
                        @include('booking_items._supplier_options')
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
            <details class="bk-fold">
                <summary class="bk-btn is-small">Hold or cancel</summary>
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
            </details>
        </div>
    @endif
</article>
