{{-- Expects $item (BookingItem with supplierPayments loaded) --}}
@foreach ($item->supplierPayments as $payment)
    <div class="bk-pay is-nested {{ $payment->isVoided() ? 'is-void' : '' }}">
        <div class="bk-pay-main">
            <span class="desk-context">
                {{ $payment->paid_at->format('j M Y') }}
                @if ($payment->supplier_name_snapshot) &middot; paid to {{ $payment->supplier_name_snapshot }} @endif
                @if ($payment->method) &middot; {{ $payment->method->label() }} @endif
                @if ($payment->isVoided()) &middot; voided: {{ $payment->voided_reason }} @endif
            </span>
        </div>
        <b class="bk-amount">{{ number_format($payment->amount, 2) }}</b>
        @unless ($payment->isVoided())
            <details class="bk-fold">
                <summary class="bk-text-btn is-danger">Void</summary>
                <form method="POST" action="{{ route('supplier-payments.void', $payment) }}" class="bk-inline"
                      onsubmit="return confirm('Void this supplier payment? This cannot be undone — record a new payment to correct it.');">
                    @csrf
                    <label class="bk-label">Reason for voiding
                        <input name="reason" required class="bk-input">
                    </label>
                    <button type="submit" class="bk-btn is-danger">Confirm void</button>
                </form>
            </details>
        @endunless
    </div>
@endforeach
