{{-- Expects $item (BookingItem with supplierPayments loaded) --}}
@foreach ($item->supplierPayments as $payment)
    <div class="bk-pay is-nested {{ $payment->isVoided() ? 'is-void' : '' }}">
        <div class="bk-pay-main">
            <span class="desk-context">
                {{ $payment->paid_at->format('j M Y') }}
                @if ($payment->supplier_name_snapshot) &middot; paid to {{ $payment->supplier_name_snapshot }} @endif
                @if ($payment->method) &middot; {{ $payment->method->label() }} @endif
                @if ($payment->isVoided()) &middot; removed: {{ $payment->voided_reason }} @endif
            </span>
        </div>
        <b class="bk-amount">{{ number_format($payment->amount, 2) }}</b>
        @unless ($payment->isVoided())
            <details class="bk-fold">
                <summary class="bk-text-btn is-danger">Entered by mistake?</summary>
                <form method="POST" action="{{ route('supplier-payments.void', $payment) }}" class="bk-inline"
                      data-confirm="Remove this payment to the supplier? It stays in the history, marked as removed.">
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
