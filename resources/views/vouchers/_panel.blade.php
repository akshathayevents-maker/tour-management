{{-- Vouchers on the booking page. Expects $booking, $trip, $activeItems, $balance and $isConfirmed. --}}
@php
    $vouchers = $booking->voucherItems();
    $waiting = $activeItems->count() - $vouchers->count();
    $noReference = $vouchers->filter(fn ($item) => blank($item->confirmation_number))->count();
    $checks = collect([
        $waiting > 0 ? "{$waiting} ".Str::plural('service', $waiting).' not confirmed yet, so left out' : null,
        $trip->travellers->isEmpty() ? 'No traveller names added, so only the customer is named' : null,
        $noReference > 0 ? "{$noReference} ".Str::plural('voucher', $noReference).' without a confirmation number' : null,
        $balance > 0 ? number_format($balance, 2).' still to be paid by the customer' : null,
    ])->filter();
    $message = "Hello {$booking->customer->name}, here are your vouchers for {$trip->destination}. Show them at each hotel, pickup and activity. Have a great trip! {$booking->company->name}";
@endphp

<section class="dash-panel is-money share" id="vouchers" aria-labelledby="vouchers-title">
    <x-dash.panel-head id="vouchers-title" icon="suppliers" title="Vouchers"
        :sub="$vouchers->isEmpty() ? null : $vouchers->count().' '.Str::plural('service', $vouchers->count()).' ready'">
        @if ($vouchers->isNotEmpty()) <a href="{{ route('vouchers.print', $booking) }}" target="_blank" class="bk-btn is-small">View and print</a> @endif
    </x-dash.panel-head>

    @if ($vouchers->isEmpty())
        <p class="dash-none">Mark a service as confirmed to create its voucher.</p>
    @endif

    @if ($vouchers->isNotEmpty() || $booking->voucher_token)
        <div class="fm-body">
            @if ($isConfirmed && $checks->isNotEmpty())
                <div class="voucher-checks">
                    <p>Check before sending</p>
                    <ul>@foreach ($checks as $check) <li>{{ $check }}</li> @endforeach</ul>
                </div>
            @endif
            {{-- The trip page above already holds the vouchers, so this is the second choice. --}}
            <details class="bk-fold" @if ($booking->voucher_token || old('share_what') === 'voucher') open @endif>
            <summary class="bk-btn is-small">Send only the vouchers</summary>
            <x-share-box :action="$isConfirmed && $vouchers->isNotEmpty() ? route('vouchers.share', $booking) : null" :customer="$booking->customer"
                :message="$message" what="voucher" :link="$booking->voucher_token ? route('vouchers.public', $booking->voucher_token) : null"
                :unshare="route('vouchers.unshare', $booking)">
                <p class="fm-note">The link always shows the latest confirmed services. No prices or payments are on it, so it can go to anyone travelling. You press send in WhatsApp.</p>
            </x-share-box>
            </details>
        </div>
    @endif
</section>
