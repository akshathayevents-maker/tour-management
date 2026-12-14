@extends('layouts.app')

@section('title', 'Booking #'.$booking->id)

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
                        <x-status-badge :color="$booking->status->badgeColor()" :label="$booking->status->label()" />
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
                        Booking #{{ $booking->id }} &middot; Created {{ $booking->created_at->format('j M Y') }}
                        @if ($booking->acceptedQuotationVersion)
                            &middot; <a href="{{ route('quotation-versions.show', $booking->acceptedQuotationVersion) }}">From quotation V{{ $booking->acceptedQuotationVersion->version_number }}</a>
                        @endif
                    </p>
                </div>
            </div>
            <div class="bk-actions">
                <a href="{{ route('trips.show', $trip) }}" class="bk-hero-btn">View trip</a>
                <a href="{{ route('bookings.print', $booking) }}" target="_blank" class="bk-hero-btn">Print</a>
                @if ($isConfirmed)
                    <form method="POST" action="{{ route('bookings.complete', $booking) }}">
                        @csrf
                        <button type="submit" class="bk-hero-btn is-main">Mark completed</button>
                    </form>
                    <details class="bk-fold">
                        <summary class="bk-hero-btn is-danger">Cancel booking</summary>
                        <form method="POST" action="{{ route('bookings.cancel', $booking) }}" class="bk-cancel"
                              onsubmit="return confirm('Cancel this booking? This cannot be undone.');">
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

        {{-- ============ Readiness at a glance ============ --}}
        <section class="bk-ready" aria-label="Trip readiness">
            @foreach ($booking->readinessRows() as $row)
                @php $unset = $row['label'] === 'Checklist' && $checklistTotal === 0; @endphp
                <div class="dep-check {{ $unset ? '' : ($row['ok'] ? 'is-ok' : 'is-open') }}">
                    <span class="dep-label">{{ $row['label'] === 'Other' ? 'Other services' : $row['label'] }}</span>
                    <span class="dep-value">{{ $unset ? 'None added' : ($row['ok'] ? '✓ ' : '').$row['state'] }}</span>
                </div>
            @endforeach
            @if ($booking->items->isEmpty())
                <div class="dep-check is-open"><span class="dep-label">Services</span><span class="dep-value">None added</span></div>
            @endif
            @php $named = $trip->travellers->count(); @endphp
            <div class="dep-check {{ $named > 0 && $named >= ($trip->travellers_count ?? 0) ? 'is-ok' : 'is-open' }}">
                <span class="dep-label">Traveller names</span>
                <span class="dep-value">{{ $named === 0 ? 'None added' : ($trip->travellers_count > $named ? "{$named} of {$trip->travellers_count} added" : '✓ '.$named.' added') }}</span>
            </div>
            <div class="dep-check {{ ! $booking->isBillable() ? '' : ($balance < 0 ? 'is-open' : ($sellTotal <= 0 ? '' : ($balance > 0 ? 'is-open' : 'is-ok'))) }}">
                <span class="dep-label">Customer balance</span>
                <span class="dep-value">{{ ! $booking->isBillable() ? 'Nothing due' : ($sellTotal <= 0 && $balance >= 0 ? 'Not priced' : ($balance > 0 ? number_format($balance, 2).' due' : ($balance < 0 ? 'Overpaid by '.number_format(abs($balance), 2) : '✓ Paid in full'))) }}</span>
            </div>
            @if ($supplierCost > 0)
                <div class="dep-check {{ $supplierPayable > 0 ? 'is-open' : 'is-ok' }}">
                    <span class="dep-label">Supplier balance</span>
                    <span class="dep-value">{{ $supplierPayable > 0 ? number_format($supplierPayable, 2).' to pay' : '✓ Paid in full' }}</span>
                </div>
            @endif
        </section>

        <div class="bk-grid">
            <div class="bk-col">
                {{-- ============ Services ============ --}}
                <section class="dash-panel is-bookings" aria-labelledby="services-title">
                    <x-dash.panel-head id="services-title" icon="services" title="Services"
                        :sub="$booking->items->isEmpty() ? 'Hotels, transport and activities for this trip' : $booking->items->count().' '.Str::plural('service', $booking->items->count()).' on this trip'" />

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
                        <details class="bk-fold bk-foot" @if ($booking->items->isEmpty()) open @endif>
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

                @include('travellers._panel', ['trip' => $trip])

                {{-- ============ Money in ============ --}}
                <section class="dash-panel is-money" aria-labelledby="payments-title">
                    <x-dash.panel-head id="payments-title" icon="payments" title="Customer payments" sub="Money coming in" />
                    @if ($sellTotal > 0 || $paidTotal > 0)
                        <div class="bk-sums">
                            <div><span>{{ $tax > 0 ? 'Total with tax' : 'Selling total' }}</span><b>{{ number_format($chargedTotal, 2) }}</b>@if ($tax > 0)<span class="bk-part">{{ number_format($sellTotal, 2) }} + {{ number_format($tax, 2) }} tax</span>@endif</div>
                            <div><span>Received</span><b>{{ number_format($paidTotal, 2) }}</b></div>
                            @if ($booking->isBillable())
                                <div><span>{{ $balance < 0 ? 'Overpaid' : 'Balance due' }}</span><b class="{{ $balance == 0 ? 'is-ok' : 'is-open' }}">{{ number_format(abs($balance), 2) }}</b></div>
                            @else
                                <div><span>Balance due</span><b>Nothing due</b></div>
                            @endif
                            <span class="dep-bar" role="img" aria-label="{{ $paidPct($paidTotal, $chargedTotal) }}% received"><span style="width: {{ $paidPct($paidTotal, $chargedTotal) }}%"></span></span>
                        </div>
                    @endif

                    @if ($sellTotal > 0 && ($isConfirmed || $booking->instalments->isNotEmpty()))
                        @include('bookings._payment_plan')
                    @endif

                    @forelse ($booking->payments as $payment)
                        <div class="bk-pay {{ $payment->isVoided() ? 'is-void' : '' }}">
                            <div class="bk-pay-main">
                                <span class="desk-title">{{ $payment->paid_at->format('j M Y') }} &middot; {{ $payment->method->label() }}</span>
                                @if ($payment->reference) <span class="desk-context">Ref: {{ $payment->reference }}</span> @endif
                                @if ($payment->isVoided()) <span class="desk-context">Voided: {{ $payment->voided_reason }}</span> @endif
                            </div>
                            <b class="bk-amount">{{ number_format($payment->amount, 2) }}</b>
                            <a href="{{ route('customer-payments.receipt', $payment) }}" target="_blank" class="dash-link">Receipt</a>
                            @unless ($payment->isVoided())
                                <details class="bk-fold">
                                    <summary class="bk-text-btn is-danger">Void</summary>
                                    <form method="POST" action="{{ route('customer-payments.void', $payment) }}" class="bk-inline"
                                          onsubmit="return confirm('Void this payment? This cannot be undone — record a new payment to correct it.');">
                                        @csrf
                                        <label class="bk-label">Reason for voiding
                                            <input name="reason" required class="bk-input">
                                        </label>
                                        <button type="submit" class="bk-btn is-danger">Confirm void</button>
                                    </form>
                                </details>
                            @endunless
                        </div>
                    @empty
                        <p class="dash-none">{{ $sellTotal > 0 ? 'No payments recorded yet.' : 'No payments yet. Add a service with a selling price to start collecting.' }}</p>
                    @endforelse

                    @if ($balance > 0)
                        <details class="bk-fold bk-foot">
                            <summary class="bk-btn is-main">Record payment</summary>
                            <form method="POST" action="{{ route('customer-payments.store', $booking) }}" class="bk-form">
                                @csrf
                                <label class="bk-label">Amount
                                    <input type="number" step="0.01" min="0.01" name="amount" value="{{ ($next = $booking->nextPaymentDue()) ? number_format($next['open'], 2, '.', '') : '' }}" required class="bk-input">
                                </label>
                                <label class="bk-label">Date
                                    <input type="date" name="paid_at" value="{{ now()->toDateString() }}" required class="bk-input">
                                </label>
                                <label class="bk-label">Method
                                    <select name="method" required class="bk-input">
                                        <option value="">Choose</option>
                                        @foreach (\App\Enums\PaymentMethod::cases() as $method)
                                            <option value="{{ $method->value }}">{{ $method->label() }}</option>
                                        @endforeach
                                    </select>
                                </label>
                                <label class="bk-label">Reference (optional)
                                    <input name="reference" placeholder="e.g. UPI ID" class="bk-input">
                                </label>
                                <label class="bk-label is-span">Notes (optional)
                                    <input name="notes" class="bk-input">
                                </label>
                                <div class="bk-form-end"><button type="submit" class="bk-btn is-main">Save payment</button></div>
                            </form>
                        </details>
                    @endif
                </section>

                {{-- ============ Money out ============ --}}
                @if ($costedItems->isNotEmpty())
                    <section class="dash-panel is-action" aria-labelledby="costs-title">
                        <x-dash.panel-head id="costs-title" icon="suppliers" title="Supplier costs" sub="Money going out" />
                        @if ($supplierCost > 0 || $supplierPaid > 0)
                            <div class="bk-sums">
                                <div><span>Total cost</span><b>{{ number_format($supplierCost, 2) }}</b></div>
                                <div><span>Paid</span><b>{{ number_format($supplierPaid, 2) }}</b></div>
                                <div><span>Still to pay</span><b class="{{ $supplierPayable > 0 ? 'is-open' : 'is-ok' }}">{{ number_format($supplierPayable, 2) }}</b></div>
                                <span class="dep-bar" role="img" aria-label="{{ $paidPct($supplierPaid, $supplierCost) }}% paid"><span style="width: {{ $paidPct($supplierPaid, $supplierCost) }}%"></span></span>
                            </div>
                        @endif
                        @foreach ($costedItems as $item)
                            @php $due = $item->amountPayable(); @endphp
                            <div class="bk-cost">
                                <div class="bk-cost-top">
                                    <div class="bk-pay-main">
                                        <span class="desk-title">{{ $item->supplier_name_snapshot ?? $item->supplier?->name ?? 'No supplier' }}</span>
                                        <span class="desk-context">{{ $item->description }}</span>
                                    </div>
                                    <div class="work-money">
                                        @if ($item->status === \App\Enums\BookingItemStatus::Cancelled)
                                            <span class="desk-context">Service cancelled</span>
                                            @if ($item->totalPaidToSupplier() > 0)
                                                <span class="desk-context">Paid {{ number_format($item->totalPaidToSupplier(), 2) }}</span>
                                            @endif
                                        @elseif ($item->cost !== null)
                                            <b class="bk-amount">{{ number_format($item->cost, 2) }}</b>
                                            <span class="desk-context {{ $due > 0 ? 'is-open' : 'is-ok' }}">
                                                Paid {{ number_format($item->totalPaidToSupplier(), 2) }} &middot; {{ $due < 0 ? 'Overpaid by '.number_format(abs($due), 2) : 'Due '.number_format($due, 2) }}
                                            </span>
                                        @else
                                            <span class="desk-context">Cost not confirmed yet</span>
                                            @if ($item->totalPaidToSupplier() > 0)
                                                <span class="desk-context">Paid {{ number_format($item->totalPaidToSupplier(), 2) }}</span>
                                            @endif
                                        @endif
                                    </div>
                                </div>

                                @include('supplier_payments._history', ['item' => $item])

                                @if ($due === null || $due > 0)
                                    <details class="bk-fold">
                                        <summary class="bk-btn is-small">Record payment</summary>
                                        <form method="POST" action="{{ route('supplier-payments.store', $item) }}" class="bk-form">
                                            @csrf
                                            <label class="bk-label">Amount
                                                <input type="number" step="0.01" min="0.01" name="amount" required class="bk-input">
                                            </label>
                                            <label class="bk-label">Date
                                                <input type="date" name="paid_at" value="{{ now()->toDateString() }}" required class="bk-input">
                                            </label>
                                            <label class="bk-label">Method (optional)
                                                <select name="method" class="bk-input">
                                                    <option value="">Choose</option>
                                                    @foreach (\App\Enums\PaymentMethod::cases() as $method)
                                            <option value="{{ $method->value }}">{{ $method->label() }}</option>
                                        @endforeach
                                                </select>
                                            </label>
                                            <label class="bk-label">Reference (optional)
                                                <input name="reference" class="bk-input">
                                            </label>
                                            <div class="bk-form-end"><button type="submit" class="bk-btn is-main">Save payment</button></div>
                                        </form>
                                    </details>
                                @endif
                            </div>
                        @endforeach
                    </section>
                @endif

                @includeWhen($costedItems->isEmpty(), 'bookings._activity')
            </div>

            <div class="bk-col">
                {{-- ============ Checklist ============ --}}
                <section class="dash-panel is-opportunities" aria-labelledby="checklist-title">
                    <x-dash.panel-head id="checklist-title" icon="checklist" title="Checklist"
                        :sub="$checklistTotal ? $checklistDone.' of '.$checklistTotal.' done' : null" />
                    @if ($checklistTotal)
                        <span class="dep-bar bk-check-bar" role="img" aria-label="{{ $paidPct($checklistDone, $checklistTotal) }}% done"><span style="width: {{ $paidPct($checklistDone, $checklistTotal) }}%"></span></span>
                    @else
                        <p class="dash-none">Nothing on the checklist yet.</p>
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
                    <form method="POST" action="{{ route('booking-checklist-items.store', $booking) }}" class="bk-foot bk-add">
                        @csrf
                        <input type="text" name="label" aria-label="New checklist item" placeholder="Add a checklist item" required class="bk-input">
                        <button type="submit" class="bk-btn">Add</button>
                    </form>
                </section>

                @include('trip_page._panel')
                @include('vouchers._panel')

                {{-- ============ Invoices ============ --}}
                <section class="dash-panel is-invoices" aria-labelledby="invoices-title">
                    <x-dash.panel-head id="invoices-title" icon="bookings" title="Invoices">
                        @if ($activeItems->whereNotNull('sell_price')->isNotEmpty())
                            <button type="submit" form="new-invoice" class="bk-btn is-small">Create invoice</button>
                        @endif
                    </x-dash.panel-head>
                    @if ($activeItems->whereNotNull('sell_price')->isNotEmpty())
                        {{-- Starts from the last rate used, so replacing an invoice does not lose the tax. --}}
                        <form method="POST" action="{{ route('invoices.store', $booking) }}" id="new-invoice" class="inv-new">
                            @csrf
                            <label class="bk-label">Tax % (optional)
                                <input type="number" inputmode="decimal" step="0.01" min="0" max="100" name="tax_rate" value="{{ old('tax_rate', $booking->invoices->sortByDesc('id')->first()?->tax_rate) }}" placeholder="No tax" class="bk-input">
                            </label>
                            <p>Tax is added to what the customer owes.</p>
                        </form>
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
                        <p class="dash-none">{{ $sellTotal > 0 ? 'No invoices issued yet.' : 'You can invoice once a service has a selling price.' }}</p>
                    @endforelse
                </section>

                {{-- Without supplier costs the left column is the short one. --}}
                @includeWhen($costedItems->isNotEmpty(), 'bookings._activity')
            </div>
        </div>
    </div>

    <x-not-available-dialog />
@endsection
