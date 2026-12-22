{{--
    Money the customer pays you. Three plain numbers (price, paid, left), the
    payments made, and one button to note a new one.
    Expects the sums worked out at the top of bookings/show.
--}}
@php
    $name = $booking->customer->name;
    $unpriced = $activeItems->whereNull('sell_price');
    $firstUnpriced = $unpriced->first();
    $pct = $paidPct($paidTotal, $chargedTotal);
    $suggest = ($nextDue = $booking->nextPaymentDue()) ? $nextDue['open'] : max(0, $balance);
    $paymentFailed = $errors->hasAny(['amount', 'paid_at', 'method', 'reference', 'notes']) && old('_money') === 'in';
    $received = $booking->totalReceived();
    $refunded = $booking->totalRefunded();
    $cancelled = ! $booking->isBillable();
    $refundFailed = $errors->hasAny(['refund_amount', 'refunded_at', 'refund_method', 'refund_reference', 'refund_reason']);
    // Most often everything paid goes back after a cancellation, or only the extra after overpaying.
    $refundSuggest = $cancelled ? $paidTotal : ($balance < 0 ? abs($balance) : null);
    $upi = $balance > 0 ? \App\Support\Upi::forBooking($booking, $suggest > 0 ? $suggest : $balance) : null;
    $remind = $balance > 0 ? ($nextDue ? \App\Support\WhatsApp::paymentReminder($booking, $nextDue) : \App\Support\WhatsApp::balanceReminder($booking)) : null;
@endphp

<section class="dash-panel is-money bk-sec money" id="payments" aria-labelledby="payments-title">
    <x-dash.panel-head id="payments-title" icon="payments" step="2" :title="'Money from '.$name"
        sub="What the customer pays you for this trip" />

    @if ($sellTotal <= 0 && $received <= 0)
        <div class="money-empty">
            <p><b>No price yet.</b> First type what {{ $name }} pays for each service. Then note their payments here.</p>
            @if ($firstUnpriced)
                <a href="#item-{{ $firstUnpriced->id }}-quick" class="bk-btn is-main" data-open-target data-focus="sell_price">Set the price</a>
            @endif
        </div>
    @else
        <div class="money-tiles">
            <div class="money-tile">
                <span>{{ $tax > 0 ? 'Total with tax' : 'Trip price' }}</span>
                <b>{{ number_format($chargedTotal, 2) }}</b>
                @if ($tax > 0) <small>{{ number_format($sellTotal, 2) }} + {{ number_format($tax, 2) }} tax</small> @endif
                @if ($unpriced->isNotEmpty()) <small class="is-open">{{ $unpriced->count() }} {{ Str::plural('service', $unpriced->count()) }} without a price</small> @endif
            </div>
            <div class="money-tile">
                <span>{{ $name }} paid</span>
                <b>{{ number_format($paidTotal, 2) }}</b>
                @if ($refunded > 0) <small>{{ number_format($received, 2) }} came in, {{ number_format($refunded, 2) }} given back</small> @endif
            </div>
            @if ($cancelled && $paidTotal > 0)
                <div class="money-tile is-open"><span>You are keeping</span><b>{{ number_format($paidTotal, 2) }}</b><small>The booking is cancelled. Give back what you do not keep as a cancellation charge.</small></div>
            @elseif ($cancelled)
                <div class="money-tile"><span>Still to get</span><b>Nothing due</b><small>{{ $refunded > 0 ? 'The booking is cancelled and everything was given back' : 'The booking is cancelled' }}</small></div>
            @elseif ($balance > 0)
                <div class="money-tile is-open"><span>Still to get</span><b>{{ number_format($balance, 2) }}</b></div>
            @elseif ($balance < 0)
                <div class="money-tile is-late"><span>Paid too much</span><b>{{ number_format(abs($balance), 2) }}</b><small>Give it back, or add what is missing</small></div>
            @else
                <div class="money-tile is-ok"><span>Still to get</span><b>✓ Fully paid</b></div>
            @endif
        </div>
        <div class="money-bar">
            <span class="dep-bar" role="img" aria-label="{{ $pct }}% paid"><span style="width: {{ $pct }}%"></span></span>
            <small>{{ $pct }}% paid</small>
        </div>

        @if ($booking->payments->isNotEmpty())
            <div class="money-list">
                <p class="money-list-title">Payments from {{ $name }}</p>
                @foreach ($booking->payments as $payment)
                    <div class="bk-pay {{ $payment->isVoided() ? 'is-void' : '' }}">
                        <div class="bk-pay-main">
                            <span class="desk-title">{{ $payment->paid_at->format('j M Y') }} &middot; {{ $payment->method->label() }}</span>
                            @if ($payment->reference) <span class="desk-context">Ref: {{ $payment->reference }}</span> @endif
                            @if ($payment->isVoided()) <span class="desk-context">Removed: {{ $payment->voided_reason }}</span> @endif
                        </div>
                        <b class="bk-amount">{{ number_format($payment->amount, 2) }}</b>
                        <a href="{{ route('customer-payments.receipt', $payment) }}" target="_blank" class="dash-link">Receipt</a>
                        @unless ($payment->isVoided())
                            <details class="bk-fold">
                                <summary class="bk-text-btn is-danger">Entered by mistake?</summary>
                                <form method="POST" action="{{ route('customer-payments.void', $payment) }}" class="bk-inline"
                                      data-confirm="Remove this payment? It stays in the history, marked as removed.">
                                    @csrf
                                    <label class="bk-label">Why remove it?
                                        <input name="reason" required class="bk-input" placeholder="e.g. Typed the wrong amount">
                                    </label>
                                    <button type="submit" class="bk-btn is-danger">Remove payment</button>
                                </form>
                            </details>
                        @endunless
                    </div>
                @endforeach
            </div>
        @endif

        @if ($booking->refunds->isNotEmpty())
            <div class="money-list">
                <p class="money-list-title">Given back to {{ $name }}</p>
                @foreach ($booking->refunds as $refund)
                    <div class="bk-pay {{ $refund->isVoided() ? 'is-void' : '' }}">
                        <div class="bk-pay-main">
                            <span class="desk-title">{{ $refund->refunded_at->format('j M Y') }} &middot; {{ $refund->method->label() }}@if ($refund->refund_number) &middot; {{ $refund->refund_number }}@endif</span>
                            @if ($refund->reason || $refund->reference) <span class="desk-context">{{ collect([$refund->reason, $refund->reference ? 'Ref: '.$refund->reference : null])->filter()->join(' · ') }}</span> @endif
                            @if ($refund->isVoided()) <span class="desk-context">Removed: {{ $refund->voided_reason }}</span> @endif
                        </div>
                        <b class="bk-amount">&minus;{{ number_format($refund->amount, 2) }}</b>
                        <a href="{{ route('customer-refunds.print', $refund) }}" target="_blank" class="dash-link">Refund note</a>
                        @unless ($refund->isVoided())
                            <details class="bk-fold">
                                <summary class="bk-text-btn is-danger">Entered by mistake?</summary>
                                <form method="POST" action="{{ route('customer-refunds.void', $refund) }}" class="bk-inline"
                                      data-confirm="Remove this refund? It stays in the history, marked as removed.">
                                    @csrf
                                    <label class="bk-label">Why remove it?
                                        <input name="reason" required maxlength="500" class="bk-input" placeholder="e.g. Typed the wrong amount">
                                    </label>
                                    <button type="submit" class="bk-btn is-danger">Remove refund</button>
                                </form>
                            </details>
                        @endunless
                    </div>
                @endforeach
            </div>
        @endif

        @if ($booking->isBillable() && $balance > 0)
            {{-- Ask for it: a WhatsApp reminder, or a QR code they scan here and now. --}}
            <div class="money-ask">
                @if ($remind) <a href="{{ $remind }}" target="_blank" rel="noopener" class="bk-btn">Remind {{ $name }} on WhatsApp</a> @endif
                @if ($upi)
                    <details class="bk-fold money-qr">
                        <summary class="bk-btn">Show UPI QR for {{ number_format($suggest > 0 ? $suggest : $balance, 2) }}</summary>
                        <div class="money-qr-box">
                            <div class="money-qr-code" role="img" aria-label="UPI QR code">{!! \App\Support\Upi::qr($upi, 200) !!}</div>
                            <p>Let {{ $name }} scan this with any UPI app. Money goes to <b>{{ $booking->company->upi_id }}</b>. Note the payment below once it arrives.</p>
                        </div>
                    </details>
                @elseif (auth()->user()->can('updateSettings', $booking->company))
                    <a href="{{ route('company-settings.edit') }}#upi_id" class="bk-text-btn">Add your UPI ID to show a QR code</a>
                @endif
            </div>
            <details class="bk-fold money-record" id="record-payment" @if ($paymentFailed) open @endif>
                <summary class="bk-btn is-main is-big">{{ $name }} paid you? Record it</summary>
                <form method="POST" action="{{ route('customer-payments.store', $booking) }}" class="money-form">
                    @csrf
                    <input type="hidden" name="_money" value="in">
                    <label class="bk-label">How much did they pay?
                        <input type="number" inputmode="decimal" step="0.01" min="0.01" name="amount" value="{{ old('amount', $suggest > 0 ? number_format($suggest, 2, '.', '') : '') }}" required class="bk-input is-big">
                        <small>{{ number_format($balance, 2) }} is still to get.</small>
                    </label>
                    <fieldset class="money-how">
                        <legend class="bk-label">How did they pay?</legend>
                        @foreach (\App\Enums\PaymentMethod::cases() as $method)
                            <label class="bk-pill"><input type="radio" name="method" value="{{ $method->value }}" required @checked(old('method') === $method->value)> {{ $method->label() }}</label>
                        @endforeach
                    </fieldset>
                    <details class="money-more">
                        <summary class="bk-text-btn">Not today, or have a reference number?</summary>
                        <div class="money-more-grid">
                            <label class="bk-label">Date paid
                                <input type="date" name="paid_at" value="{{ old('paid_at', now()->toDateString()) }}" required class="bk-input">
                            </label>
                            <label class="bk-label">Reference (optional)
                                <input name="reference" value="{{ old('reference') }}" placeholder="e.g. UPI transaction ID" class="bk-input">
                            </label>
                            <label class="bk-label is-wide">Note (optional)
                                <input name="notes" value="{{ old('notes') }}" class="bk-input">
                            </label>
                        </div>
                    </details>
                    @if ($paymentFailed) <p class="fm-error" role="alert">{{ $errors->first('amount') ?: $errors->first('method') ?: $errors->first('paid_at') ?: $errors->first('reference') }}</p> @endif
                    <div class="bk-form-end"><button type="submit" class="bk-btn is-main">Save payment</button></div>
                </form>
            </details>
        @endif

        {{-- Giving money back: up front after a cancellation or overpayment, otherwise one quiet line. --}}
        @if ($paidTotal > 0)
            <details class="bk-fold money-record money-giveback" id="give-back" @if ($refundFailed) open @endif>
                <summary @class(['bk-btn is-big' => $refundSuggest, 'bk-text-btn' => ! $refundSuggest])>{{ $refundSuggest ? 'Gave money back to '.$name.'? Note it' : 'Gave some money back? Note a refund' }}</summary>
                <form method="POST" action="{{ route('customer-refunds.store', $booking) }}" class="money-form">
                    @csrf
                    <label class="bk-label">How much did you give back?
                        <input type="number" inputmode="decimal" step="0.01" min="0.01" max="{{ number_format($paidTotal, 2, '.', '') }}" name="refund_amount" value="{{ old('refund_amount', $refundSuggest ? number_format($refundSuggest, 2, '.', '') : '') }}" required class="bk-input is-big">
                        <small>{{ $cancelled ? 'What you keep is your cancellation charge.' : 'At most '.number_format($paidTotal, 2).', what they have paid.' }}</small>
                    </label>
                    <fieldset class="money-how">
                        <legend class="bk-label">How did you give it back?</legend>
                        @foreach (\App\Enums\PaymentMethod::cases() as $method)
                            <label class="bk-pill"><input type="radio" name="refund_method" value="{{ $method->value }}" required @checked(old('refund_method') === $method->value)> {{ $method->label() }}</label>
                        @endforeach
                    </fieldset>
                    <label class="bk-label">Why? (optional)
                        <input name="refund_reason" value="{{ old('refund_reason') }}" maxlength="500" placeholder="{{ $cancelled ? 'e.g. Trip cancelled, kept 2,000 as charge' : 'e.g. Paid twice by mistake' }}" class="bk-input">
                    </label>
                    <details class="money-more">
                        <summary class="bk-text-btn">Not today, or have a reference number?</summary>
                        <div class="money-more-grid">
                            <label class="bk-label">Date given back
                                <input type="date" name="refunded_at" value="{{ old('refunded_at', now()->toDateString()) }}" max="{{ now()->toDateString() }}" required class="bk-input">
                            </label>
                            <label class="bk-label">Reference (optional)
                                <input name="refund_reference" value="{{ old('refund_reference') }}" maxlength="255" placeholder="e.g. UPI transaction ID" class="bk-input">
                            </label>
                        </div>
                    </details>
                    @if ($refundFailed) <p class="fm-error" role="alert">{{ $errors->first('refund_amount') ?: $errors->first('refund_method') ?: $errors->first('refunded_at') ?: $errors->first('refund_reason') }}</p> @endif
                    <div class="bk-form-end"><button type="submit" class="bk-btn is-main">Save refund</button></div>
                </form>
            </details>
        @endif

        @if ($sellTotal > 0 && ($isConfirmed || $booking->instalments->isNotEmpty()))
            <details class="bk-optional money-plan" @if ($booking->instalments->isNotEmpty() || $errors->has('instalments*')) open @endif>
                <summary><b>Pay in parts</b> <span class="bk-pill-tag">Optional</span> <small>{{ $booking->instalments->isNotEmpty() ? $booking->instalments->count().' due dates agreed' : 'Agree an advance now and the rest later' }}</small></summary>
                @include('bookings._payment_plan')
            </details>
        @endif
    @endif
</section>
