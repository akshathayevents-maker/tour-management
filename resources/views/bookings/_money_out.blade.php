{{--
    Money you pay suppliers: what each one charges, what you paid, what is
    left, and what you keep from the trip. Expects the sums worked out at the
    top of bookings/show, with $costedItems (services that have a supplier,
    a cost or a payment).
--}}
@php
    $withSupplier = $activeItems->whereNotNull('supplier_id');
    $noPrice = $withSupplier->whereNull('cost');
    $keep = $booking->profit();
    $keepWhy = $booking->profitUnknownReason();
    $pct = $paidPct($supplierPaid, $supplierCost);
    $failedFor = old('_money') === 'out' ? (int) old('_item') : null;
@endphp

<section class="dash-panel is-action bk-sec money" id="supplier-money" aria-labelledby="costs-title">
    <x-dash.panel-head id="costs-title" icon="suppliers" step="3" title="Money to suppliers"
        sub="What you pay the hotel, cab and others for this trip" />

    <div class="money-tiles">
        <div class="money-tile">
            <span>They charge you</span>
            <b>{{ number_format($supplierCost, 2) }}</b>
            @if ($noPrice->isNotEmpty()) <small class="is-open">{{ $noPrice->count() }} {{ Str::plural('price', $noPrice->count()) }} not known yet</small> @endif
        </div>
        <div class="money-tile">
            <span>You paid them</span>
            <b>{{ number_format($supplierPaid, 2) }}</b>
        </div>
        @if ($supplierPayable > 0)
            <div class="money-tile is-open"><span>Still to pay</span><b>{{ number_format($supplierPayable, 2) }}</b>@if ($noPrice->isNotEmpty())<small>plus what the unknown {{ Str::plural('price', $noPrice->count()) }} will be</small>@endif</div>
        @elseif ($supplierCost > 0 && $noPrice->isEmpty())
            <div class="money-tile is-ok"><span>Still to pay</span><b>✓ All paid</b></div>
        @else
            <div class="money-tile"><span>Still to pay</span><b>Not known</b><small>Add {{ $noPrice->count() === 1 ? 'the missing price' : 'the missing prices' }} first</small></div>
        @endif
    </div>
    @if ($supplierCost > 0 && $noPrice->isEmpty())
        <div class="money-bar">
            <span class="dep-bar" role="img" aria-label="{{ $pct }}% paid"><span style="width: {{ $pct }}%"></span></span>
            <small>{{ $pct }}% paid</small>
        </div>
    @endif

    @if ($keep !== null)
        <p class="money-keep {{ $keep < 0 ? 'is-loss' : '' }}" id="profit">
            <span>{{ $keep < 0 ? 'You lose on this trip' : 'Your profit on this trip' }}</span>
            <b>{{ number_format(abs($keep), 2) }}</b>
            @if ($booking->profitPercent() !== null) <span class="money-keep-pct">{{ $booking->profitPercent() }}% of the price</span> @endif
            <small>{{ $name ?? $booking->customer->name }} pays {{ number_format($sellTotal, 2) }} &minus; suppliers charge {{ number_format($supplierCost, 2) }}{{ $tax > 0 ? '. Tax is left out: it goes to the government.' : '' }}</small>
        </p>
    @elseif ($sellTotal > 0)
        <p class="money-keep is-unknown" id="profit">
            <span>Profit not known yet</span>
            <small>{{ $keepWhy }}. It shows here once every price is in.</small>
        </p>
    @endif

    <div class="money-suppliers">
        @foreach ($costedItems as $item)
            @php
                $due = $item->amountPayable();
                $paid = $item->totalPaidToSupplier();
                $who = $item->supplier_name_snapshot ?? $item->supplier?->name;
                $cancelled = $item->status === \App\Enums\BookingItemStatus::Cancelled;
                [$state, $tone] = match (true) {
                    $cancelled => ['Service cancelled', ''],
                    $item->cost === null => ['Cost not confirmed yet', 'is-quiet'],
                    $due < 0 => ['Overpaid by '.number_format(abs($due), 2), 'is-late'],
                    $due > 0 => [number_format($due, 2).' left to pay', 'is-open'],
                    default => ['✓ Paid in full', 'is-ok'],
                };
            @endphp
            <article class="money-supplier {{ $cancelled ? 'is-void' : '' }}">
                <header>
                    <div>
                        <b>{{ $who ?? 'No supplier chosen' }}</b>
                        <small>{{ $item->description }}</small>
                    </div>
                    <span class="money-chip {{ $tone }}">{{ $state }}</span>
                </header>
                <dl class="money-facts">
                    <div><dt>Charges</dt><dd>{{ $item->cost !== null ? number_format($item->cost, 2) : 'Not known' }}</dd></div>
                    <div><dt>Paid</dt><dd>{{ number_format($paid, 2) }}</dd></div>
                    @if ($item->cost !== null && ! $cancelled)
                        <div><dt>Left</dt><dd class="{{ $due > 0 ? 'is-open' : '' }}">{{ number_format(max(0, $due), 2) }}</dd></div>
                    @endif
                </dl>

                @include('supplier_payments._history', ['item' => $item])

                @unless ($cancelled)
                    <div class="money-acts">
                        @if ($item->cost === null)
                            <a href="#item-{{ $item->id }}-quick" class="bk-btn is-small" data-open-target data-focus="cost">Add what {{ $who ?? 'they' }} charges</a>
                        @endif
                        @if ($due === null || $due > 0)
                            <details class="bk-fold money-record" @if ($failedFor === $item->id) open @endif>
                                <summary class="bk-btn is-small is-main">Paid {{ $who ?? 'them' }}? Record it</summary>
                                <form method="POST" action="{{ route('supplier-payments.store', $item) }}" class="money-form">
                                    @csrf
                                    <input type="hidden" name="_money" value="out">
                                    <input type="hidden" name="_item" value="{{ $item->id }}">
                                    <label class="bk-label">How much did you pay?
                                        <input type="number" inputmode="decimal" step="0.01" min="0.01" name="amount" value="{{ $failedFor === $item->id ? old('amount') : ($due > 0 ? number_format($due, 2, '.', '') : '') }}" required class="bk-input is-big">
                                    </label>
                                    <fieldset class="money-how">
                                        <legend class="bk-label">How? <small>(optional)</small></legend>
                                        @foreach (\App\Enums\PaymentMethod::cases() as $method)
                                            <label class="bk-pill"><input type="radio" name="method" value="{{ $method->value }}"> {{ $method->label() }}</label>
                                        @endforeach
                                    </fieldset>
                                    <details class="money-more">
                                        <summary class="bk-text-btn">Not today, or have a reference number?</summary>
                                        <div class="money-more-grid">
                                            <label class="bk-label">Date paid
                                                <input type="date" name="paid_at" value="{{ now()->toDateString() }}" required class="bk-input">
                                            </label>
                                            <label class="bk-label">Reference (optional)
                                                <input name="reference" class="bk-input">
                                            </label>
                                        </div>
                                    </details>
                                    @if ($failedFor === $item->id) <p class="fm-error" role="alert">{{ $errors->first('amount') ?: $errors->first('paid_at') ?: $errors->first('method') }}</p> @endif
                                    <div class="bk-form-end"><button type="submit" class="bk-btn is-main">Save payment</button></div>
                                </form>
                            </details>
                        @endif
                    </div>
                @endunless
            </article>
        @endforeach
    </div>
</section>
