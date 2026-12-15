{{-- The customer's trip page on the booking page. Expects $booking, $trip, $activeItems, $isConfirmed and $chargedTotal. --}}
@php
    $planDays = $trip->itinerary?->days ?? collect();
    $emptyDays = $planDays->filter(fn ($day) => $day->items->isEmpty() && blank($day->notes))->count();
    $open = $activeItems->count() - $booking->voucherItems()->count();
    $unpriced = $activeItems->whereNull('sell_price')->count();
    $checks = collect([
        $planDays->isEmpty() ? 'No day plan yet, so that part is left out' : null,
        $emptyDays > 0 ? "{$emptyDays} ".Str::plural('day', $emptyDays).' in the plan with nothing on '.($emptyDays === 1 ? 'it' : 'them') : null,
        $open > 0 ? "{$open} ".Str::plural('service', $open).' not confirmed yet, shown as still being arranged' : null,
        $unpriced > 0 ? "{$unpriced} ".Str::plural('service', $unpriced).' without a price, so the total is too low' : null,
        $chargedTotal > 0 && $booking->instalments->isEmpty() && $booking->amountRemaining() > 0 ? 'No payment dates set, so only the balance is shown' : null,
        blank($booking->company->phone) ? 'Your company has no phone number saved, so they cannot call or message you from the page. Your admin can add it in Company settings' : null,
    ])->filter();
    $message = "Hello {$booking->customer->name}, here is your {$trip->destination} trip: day plan, vouchers and payments in one place. Keep this link, it always shows the latest. {$booking->company->name}";
@endphp

@if ($isConfirmed || $booking->trip_token)
    <section class="dash-panel is-later share bk-sec" id="trip-page" aria-labelledby="trip-page-title">
        <x-dash.panel-head id="trip-page-title" icon="departures" title="Send to the customer"
            :sub="$booking->trip_token ? 'Trip page sent. It updates by itself.' : 'One WhatsApp link with their services and payments'">
            <a href="{{ route('trip-page.preview', $booking) }}" target="_blank" class="bk-btn is-small">Preview</a>
        </x-dash.panel-head>
        <div class="fm-body">
            <details class="bk-fold" @if (old('share_what') === 'trip page') open @endif>
            <summary class="bk-btn {{ $booking->trip_token ? '' : 'is-main' }}">{{ $booking->trip_token ? 'Send again or copy link' : 'Send trip page on WhatsApp' }}</summary>
            @if ($isConfirmed && $checks->isNotEmpty())
                <div class="voucher-checks">
                    <p>Check before sending</p>
                    <ul>@foreach ($checks as $check) <li>{{ $check }}</li> @endforeach</ul>
                </div>
            @endif
            <x-share-box :action="$isConfirmed ? route('trip-page.share', $booking) : null" :customer="$booking->customer"
                :message="$message" what="trip page" :link="$booking->trip_token ? route('trip-page.public', $booking->trip_token) : null"
                :unshare="route('trip-page.unshare', $booking)">
                <p class="fm-note">Send it once: later changes show by themselves. Anyone with the link also sees what was paid and what is left. You press send in WhatsApp.</p>
            </x-share-box>
            </details>
        </div>
    </section>
@endif
