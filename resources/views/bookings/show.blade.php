@extends('layouts.app')

@section('title', $booking->trip->destination.' · '.$booking->customer->name)

@section('content')
    @php
        // Sums of each service's own methods. Cancelled services are left
        // out, the same rule as Booking::totalSellPrice() and the Money page.
        $activeItems = $booking->items->where('status', '!=', \App\Enums\BookingItemStatus::Cancelled);
        $supplierCost = (float) $activeItems->sum('cost');
        $supplierPaid = (float) $activeItems->sum(fn ($item) => $item->totalPaidToSupplier());
        $supplierPayable = (float) $activeItems->sum(fn ($item) => max(0, $item->amountPayable() ?? 0));

        $trip = $booking->trip;
        $sellTotal = $booking->totalSellPrice();
        $tax = $booking->taxAmount();
        $chargedTotal = $booking->totalCharged();
        $paidTotal = $booking->totalPaid();
        $balance = $booking->amountRemaining();
        $paidPct = fn (float $paid, float $total) => $total > 0 ? (int) max(0, min(100, floor($paid / $total * 100))) : 0;
        $locked = $booking->isOperationallyLocked();
        $isConfirmed = $booking->status === \App\Enums\BookingStatus::Confirmed;
        $daysToGo = $trip->start_date ? (int) now()->startOfDay()->diffInDays($trip->start_date->copy()->startOfDay(), false) : null;
        $checklistTotal = $booking->checklistItems->count();
        // "Confirmed" on the booking only means the customer said yes. Until every
        // supplier has said yes too, the badge says the trip is still being arranged.
        $arranged = $activeItems->isNotEmpty() && $activeItems->every(fn ($item) => $item->status === \App\Enums\BookingItemStatus::Confirmed);
        $badge = $isConfirmed && ! $arranged ? ['amber', 'Being arranged'] : ($isConfirmed ? ['green', 'All confirmed'] : [$booking->status->badgeColor(), $booking->status->label()]);
        $tripStarted = $daysToGo === null || $daysToGo <= 0;
        $checklistDone = $booking->checklistItems->filter->isDone()->count();

        // Show any item that has a supplier, a cost, OR a payment already
        // recorded against it — an advance can legitimately be paid before
        // either of those is set (see BookingItem::amountPayable()).
        $costedItems = $booking->items->filter(
            fn ($item) => $item->supplier_id !== null || $item->cost !== null || $item->supplierPayments->isNotEmpty()
        );
    @endphp

    <div class="dash bk">
        {{-- ============ Ticket: who, where, when ============ --}}
        <header class="bk-hero">
            <div class="bk-hero-main">
                @if ($trip->start_date)
                    <div class="bk-dates">
                        <div><span class="dep-day">{{ $trip->start_date->format('j') }}</span><span class="dep-month">{{ $trip->start_date->format('M Y') }}</span></div>
                        @if ($trip->end_date && ! $trip->end_date->isSameDay($trip->start_date))
                            <span class="bk-dates-to" aria-label="to">&rarr;</span>
                            <div><span class="dep-day">{{ $trip->end_date->format('j') }}</span><span class="dep-month">{{ $trip->end_date->format('M Y') }}</span></div>
                        @endif
                    </div>
                @endif
                <div class="bk-hero-title">
                    <div class="bk-badges">
                        <x-status-badge :color="$badge[0]" :label="$badge[1]" />
                        @if ($booking->isBillable() && ($profit = $booking->profit()) !== null)
                            <a href="#profit" class="dep-countdown bk-profit {{ $profit < 0 ? 'is-loss' : '' }}">{{ $profit < 0 ? 'Loss' : 'Profit' }} {{ number_format(abs($profit), 0) }}@if ($booking->profitPercent() !== null) &middot; {{ abs($booking->profitPercent()) }}%@endif</a>
                        @endif
                        @if ($booking->isInProgress())
                            <span class="dep-countdown is-live">Travelling now</span>
                        @elseif ($isConfirmed && $daysToGo !== null && $daysToGo >= 0)
                            <span class="dep-countdown {{ $daysToGo <= 7 ? 'is-near' : '' }}">{{ $daysToGo === 0 ? 'Leaves today' : ($daysToGo === 1 ? 'Leaves tomorrow' : "Leaves in {$daysToGo} days") }}</span>
                        @endif
                    </div>
                    <h2>{{ $trip->destination }}</h2>
                    <p>
                        <a href="{{ route('customers.show', $booking->customer) }}">{{ $booking->customer->name }}</a>
                        @if ($booking->customer->phone) &middot; <a href="tel:{{ $booking->customer->phone }}">{{ $booking->customer->phone }}</a> @endif
                        @if ($trip->travellers_count) &middot; {{ $trip->travellers_count }} {{ Str::plural('traveller', $trip->travellers_count) }} @endif
                    </p>
                    <p class="bk-hero-meta">
                        Trip #{{ $trip->number }} &middot; Started {{ $booking->created_at->format('j M Y') }}
                        @if ($trip->enquiry) &middot; <a href="{{ route('enquiries.show', $trip->enquiry) }}">From their enquiry</a> @endif
                        @if ($booking->acceptedQuotationVersion)
                            &middot; <a href="{{ route('quotation-versions.show', $booking->acceptedQuotationVersion) }}">From quotation V{{ $booking->acceptedQuotationVersion->version_number }}</a>
                        @endif
                    </p>
                </div>
            </div>
            <div class="bk-actions">
                @if ($whatsApp ?? null) <a href="{{ $whatsApp }}" target="_blank" rel="noopener" class="bk-hero-btn">WhatsApp</a> @endif
                <a href="{{ route('trips.edit', $trip) }}" class="bk-hero-btn">Edit trip</a>
                <details class="bk-fold bk-more-menu">
                    <summary class="bk-hero-btn">More ▾</summary>
                    <div class="bk-menu">
                        <a href="{{ route('bookings.print', $booking) }}" target="_blank">Print booking #{{ $booking->number }}</a>
                        @if ($trip->itinerary?->days->isNotEmpty()) <a href="{{ route('trips.itinerary.print', $trip) }}" target="_blank">Print day plan</a> @endif
                        @if ($supplierCheck ?? null) <a href="{{ $supplierCheck }}">Check which suppliers are free</a> @endif
                        <a href="{{ route('trips.copy.create', $trip) }}">Copy this trip for someone else</a>
                    </div>
                </details>
                @if ($isConfirmed)
                    {{-- Only once they have left: before that, "completed" is never the next thing to do. --}}
                    @if ($tripStarted)
                        <form method="POST" action="{{ route('bookings.complete', $booking) }}">
                            @csrf
                            <button type="submit" class="bk-hero-btn is-main">Mark completed</button>
                        </form>
                    @endif
                    <details class="bk-fold">
                        <summary class="bk-hero-btn is-danger">Cancel booking</summary>
                        <form method="POST" action="{{ route('bookings.cancel', $booking) }}" class="bk-cancel"
                              data-confirm="Cancel this booking? This cannot be undone.">
                            @csrf
                            <label class="bk-label">Reason (optional)
                                <input name="cancellation_reason" class="bk-input">
                            </label>
                            <button type="submit" class="bk-btn is-danger">Confirm cancellation</button>
                        </form>
                    </details>
                @endif
            </div>
        </header>

        @if ($booking->status === \App\Enums\BookingStatus::Cancelled && $booking->cancellation_reason)
            <x-alert type="error">Cancelled: {{ $booking->cancellation_reason }}</x-alert>
        @endif

        <x-owner-bar :record="$booking" type="booking" />

        @if (($otherBookings ?? collect())->isNotEmpty())
            <p class="bk-other">
                {{ $booking->isBillable() ? 'Earlier on this trip:' : 'You are looking at a cancelled booking.' }}
                @foreach ($otherBookings as $other)
                    <a href="{{ $other->isBillable() ? route('trips.show', $trip) : route('trips.show', [$trip, 'booking' => $other->getRouteKey()]) }}">Booking #{{ $other->number }} ({{ strtolower($other->status->label()) }})</a>@if (! $loop->last), @endif
                @endforeach
            </p>
        @endif

        {{-- ============ What is left, in order ============ --}}
        @unless ($locked)
            @include('bookings._next')
        @endunless

        <div class="bk-grid">
            <div class="bk-col">
                {{-- ============ Services ============ --}}
                @php
                    $readyItems = $activeItems->filter(fn ($item) => $item->sell_price !== null && $item->status === \App\Enums\BookingItemStatus::Confirmed)->count();
                @endphp
                <section class="dash-panel is-bookings bk-sec" id="services" aria-labelledby="services-title">
                    <x-dash.panel-head id="services-title" icon="services" step="1" title="What you are booking"
                        :sub="$activeItems->isEmpty() ? 'Add the hotel, cab or activity you arrange' : $readyItems.' of '.$activeItems->count().' ready (price set and confirmed)'" />

                    @if (! $locked && $booking->acceptedQuotationVersion && $booking->acceptedQuotationVersion->lineItems->isNotEmpty())
                        <details class="bk-quote" @if ($booking->items->isEmpty()) open @endif>
                            <summary>From the quotation ({{ $booking->acceptedQuotationVersion->lineItems->count() }})</summary>
                            @foreach ($booking->acceptedQuotationVersion->lineItems as $line)
                                <div class="bk-quote-row">
                                    <span>{{ $line->description }}</span>
                                    <b>{{ number_format($line->sell_price, 2) }}</b>
                                    <form method="POST" action="{{ route('booking-items.store', $booking) }}">
                                        @csrf
                                        <input type="hidden" name="description" value="{{ $line->description }}">
                                        <input type="hidden" name="category" value="{{ $line->category?->value }}">
                                        <input type="hidden" name="sell_price" value="{{ $line->sell_price }}">
                                        <button type="submit" class="bk-btn is-small">Convert to service</button>
                                    </form>
                                </div>
                            @endforeach
                        </details>
                    @endif

                    @forelse ($booking->items as $item)
                        @include('booking_items._item', ['item' => $item, 'locked' => $locked])
                    @empty
                        <p class="dash-none">No services added yet.</p>
                    @endforelse

                    @if ($locked)
                        <p class="bk-foot">This booking is {{ strtolower($booking->status->label()) }} — services are read-only.</p>
                    @else
                        <details class="bk-fold bk-foot" id="add-service" @if ($booking->items->isEmpty()) open @endif>
                            <summary class="bk-btn">+ Add a service</summary>
                            <form method="POST" action="{{ route('booking-items.store', $booking) }}" class="bk-form"
                                  data-supplier-suggestions data-suggestions-url="{{ route('bookings.supplier-suggestions', $booking) }}">
                                @csrf
                                <label class="bk-label is-wide">Service
                                    <input type="text" name="description" placeholder="e.g. Beach resort, 3 nights" required class="bk-input">
                                </label>
                                <label class="bk-label">Category
                                    <select name="category" data-suggestion-trigger class="bk-input">
                                        <option value="">Optional</option>
                                        @foreach (\App\Enums\QuotationLineCategory::cases() as $category)
                                            <option value="{{ $category->value }}">{{ $category->label() }}</option>
                                        @endforeach
                                    </select>
                                </label>
                                <label class="bk-label">Start date
                                    <input type="date" name="start_at" data-suggestion-trigger class="bk-input">
                                </label>
                                <label class="bk-label">End date
                                    <input type="date" name="end_at" data-suggestion-trigger class="bk-input">
                                </label>
                                <label class="bk-label">Supplier
                                    <select name="supplier_id" data-supplier-select class="bk-input">
                                        <option value="">Add a start date first</option>
                                    </select>
                                </label>
                                @include('bookings._supplier_check')
                                <label class="bk-label">Selling price
                                    <input type="number" step="0.01" min="0" name="sell_price" class="bk-input">
                                </label>
                                <label class="bk-label">Supplier cost
                                    <input type="number" step="0.01" min="0" name="cost" class="bk-input">
                                </label>
                                <div class="bk-form-end">
                                    <button type="submit" class="bk-btn is-main">Add service</button>
                                    <p class="desk-context" data-suggestion-status role="status"></p>
                                </div>
                            </form>
                        </details>
                    @endif
                </section>

                {{-- ============ Money in, money out ============ --}}
                @include('bookings._money_in')
                @if ($costedItems->isNotEmpty())
                    @include('bookings._money_out')
                @endif

                @include('travellers._panel', ['trip' => $trip, 'step' => $costedItems->isNotEmpty() ? 4 : 3])
                @include('trip_documents._panel')

                {{-- Optional: many trips are only a hotel, so the day plan starts folded away. --}}
                <details class="bk-optional" id="day-plan" @if ($trip->itinerary?->days->isNotEmpty()) open @endif>
                    <summary><b>Day plan</b> <span class="bk-pill-tag">Optional</span> <small>{{ $trip->itinerary?->days->isNotEmpty() ? $trip->itinerary->days->count().' '.Str::plural('day', $trip->itinerary->days->count()) : 'Only if you send them a day-by-day plan' }}</small></summary>
                    @include('itineraries._panel')
                </details>
            </div>

            <div class="bk-col">
                {{-- Worth sending once something is priced; before that it would show the customer an empty trip. --}}
                @if ($sellTotal > 0 || $booking->trip_token)
                    @include('trip_page._panel')
                @else
                    <details class="bk-optional">
                        <summary><b>Send to the customer</b> <small>Once prices are set: one WhatsApp link with their trip</small></summary>
                        @include('trip_page._panel')
                    </details>
                @endif
                {{-- Vouchers and invoices appear once they can be used, so a new booking shows only what matters now. --}}
                @if ($booking->voucherItems()->isNotEmpty())
                    @include('vouchers._panel')
                @endif

                {{-- ============ Invoices ============ --}}
                @if ($sellTotal > 0 || $booking->invoices->isNotEmpty())
                <section class="dash-panel is-invoices bk-sec" id="invoices" aria-labelledby="invoices-title">
                    <x-dash.panel-head id="invoices-title" icon="bookings" title="Invoices" tag="Optional"
                        :sub="$booking->invoices->isEmpty() ? 'Only if the customer needs a bill' : null" />
                    @if ($activeItems->whereNotNull('sell_price')->isNotEmpty())
                        {{-- Starts from the last rate used (or the company's usual one), so replacing an invoice does not lose the tax. --}}
                        @php
                            $billTo = $booking->customer;
                            $gstErrors = $errors->hasAny(['billing_name', 'gstin', 'state_code', 'billing_address']);
                            $companyGst = filled($booking->company->gstin);
                        @endphp
                        <details class="bk-fold bk-foot" @if ($errors->hasAny(['tax_rate', 'billing_name', 'gstin', 'state_code', 'billing_address'])) open @endif>
                            <summary class="bk-btn is-small">Create invoice</summary>
                            <form method="POST" action="{{ route('invoices.store', $booking) }}" id="new-invoice" class="inv-new">
                                @csrf
                                <label class="bk-label">Tax % (leave empty for no tax)
                                    <input type="number" inputmode="decimal" step="0.01" min="0" max="100" name="tax_rate" value="{{ old('tax_rate', $booking->invoices->sortByDesc('id')->first()?->tax_rate ?? $booking->company->default_tax_rate) }}" placeholder="No tax" class="bk-input">
                                </label>
                                @error('tax_rate') <p class="fm-error">{{ $message }}</p> @enderror
                                <p>Tax is added to what the customer owes.@if ($companyGst) It is split into CGST + SGST, or IGST for another state.@endif</p>

                                {{-- Who the bill is for. Filled from the customer; open only when it needs changing. --}}
                                <details class="inv-billto" @if ($gstErrors) open @endif>
                                    <summary class="bk-text-btn">Billed to: <b>{{ $billTo->billing_name ?: $billTo->name }}</b>{{ $billTo->gstin ? ' · GST '.$billTo->gstin : '' }} <span>(change)</span></summary>
                                    <label class="bk-label">Name on the bill
                                        <input name="billing_name" value="{{ old('billing_name', $billTo->billing_name) }}" maxlength="255" placeholder="{{ $billTo->name }}" class="bk-input">
                                    </label>
                                    @error('billing_name') <p class="fm-error">{{ $message }}</p> @enderror
                                    <label class="bk-label">Their GST number (optional)
                                        <input name="gstin" value="{{ old('gstin', $billTo->gstin) }}" maxlength="20" autocapitalize="characters" autocomplete="off" placeholder="e.g. 33ABCDE1234F1Z5" class="bk-input">
                                    </label>
                                    @error('gstin') <p class="fm-error">{{ $message }}</p> @enderror
                                    <label class="bk-label">Their state (place of supply)
                                        <select name="state_code" class="bk-input">
                                            <option value="">{{ $companyGst && $booking->company->state_code ? 'Same as yours ('.\App\Support\Gst::stateName($booking->company->state_code).')' : 'Not chosen' }}</option>
                                            @foreach (\App\Support\Gst::STATES as $code => $state)
                                                <option value="{{ $code }}" @selected(old('state_code', $billTo->state_code) === $code)>{{ $state }}</option>
                                            @endforeach
                                        </select>
                                    </label>
                                    @error('state_code') <p class="fm-error">{{ $message }}</p> @enderror
                                    <label class="bk-label">Billing address (optional)
                                        <textarea name="billing_address" rows="2" maxlength="500" class="bk-input">{{ old('billing_address', $billTo->billing_address) }}</textarea>
                                    </label>
                                    @error('billing_address') <p class="fm-error">{{ $message }}</p> @enderror
                                    <input type="hidden" name="save_to_customer" value="0">
                                    <label class="inv-save"><input type="checkbox" name="save_to_customer" value="1" @checked(old('save_to_customer', '1') === '1')> Remember for {{ $billTo->name }}'s next invoices</label>
                                </details>
                                <button type="submit" class="bk-btn is-main">Create invoice</button>
                            </form>
                        </details>
                    @endif
                    @forelse ($booking->invoices as $invoice)
                        <a href="{{ route('invoices.show', $invoice) }}" class="bk-pay bk-invoice {{ $invoice->isCancelled() ? 'is-void' : '' }}">
                            <div class="bk-pay-main">
                                <span class="desk-title">{{ $invoice->invoice_number }}</span>
                                <span class="desk-context">{{ $invoice->isCancelled() ? 'Cancelled' : 'Issued' }}{{ $invoice->issued_at ? ' · '.$invoice->issued_at->format('j M Y') : '' }}</span>
                            </div>
                            <b class="bk-amount">{{ number_format($invoice->total, 2) }}</b>
                        </a>
                    @empty
                        <p class="dash-none">No invoices issued yet.</p>
                    @endforelse
                </section>
                @endif

                {{-- ============ Checklist ============ --}}
                {{-- Your own reminders: optional, so folded to one line until opened. --}}
                <details class="bk-optional" id="reminders" @if ($errors->has('label')) open @endif>
                    <summary><b>Reminders</b> <span class="bk-pill-tag">Optional</span> <small>{{ $checklistTotal ? $checklistDone.' of '.$checklistTotal.' ticked' : 'Your own notes to tick off' }}</small></summary>
                <section class="dash-panel is-opportunities bk-sec" aria-labelledby="checklist-title">
                    <x-dash.panel-head id="checklist-title" icon="checklist" title="Reminders"
                        :sub="$checklistTotal ? $checklistDone.' of '.$checklistTotal.' done. Remove any that do not apply.' : 'Your own notes to tick off'" />
                    @if ($checklistTotal)
                        <span class="dep-bar bk-check-bar" role="img" aria-label="{{ $paidPct($checklistDone, $checklistTotal) }}% done"><span style="width: {{ $paidPct($checklistDone, $checklistTotal) }}%"></span></span>
                    @else
                        <p class="dash-none">Nothing to tick. Add your own reminder below.</p>
                    @endif
                    @foreach (\App\Enums\ChecklistPhase::cases() as $phase)
                        @php $phaseItems = $booking->checklistItems->where('phase', $phase); @endphp
                        @if ($phaseItems->isNotEmpty())
                            <div class="bk-phase">
                                <p><b>{{ $phase->label() }}</b> <span>{{ $phaseItems->filter->isDone()->count() }}/{{ $phaseItems->count() }}</span></p>
                                @foreach ($phaseItems as $item)
                                    @include('booking_checklist._item', ['item' => $item])
                                @endforeach
                            </div>
                        @endif
                    @endforeach
                    <details class="bk-fold bk-foot" @error('label') open @enderror>
                        <summary class="bk-text-btn">+ Add a reminder</summary>
                        <form method="POST" action="{{ route('booking-checklist-items.store', $booking) }}" class="bk-add">
                            @csrf
                            <input type="text" name="label" aria-label="New reminder" placeholder="e.g. Call driver the evening before" required class="bk-input">
                            <button type="submit" class="bk-btn">Add</button>
                        </form>
                    </details>
                </section>
                </details>

                @if ($trip->enquiry)
                    <details class="bk-optional">
                        <summary><b>What they asked for</b> <small>From their enquiry</small></summary>
                        <x-enquiry-wishes :enquiry="$trip->enquiry" />
                    </details>
                @endif

                @if (($followUpTotal ?? 0) > 0)
                    @include('follow_ups._panel', ['subjectType' => 'trip', 'subjectId' => $trip->id, 'hideSubject' => true])
                @endif

                @include('bookings._activity')
            </div>
        </div>
    </div>

    <x-not-available-dialog />
@endsection
