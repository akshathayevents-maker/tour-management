{{--
    Every quotation version and booking of one trip.
    Expects $trip (quotation.versions.lineItems, bookings.items, bookings.payments loaded) and $journey. Optional $budget, and $viewing (id of the version already on screen).
--}}
@php
    $versions = $trip->quotation?->versions ?? collect();
    $latest = $versions->first();
    $accepted = $trip->quotation?->acceptedVersion();
    $live = $trip->bookings->filter->isBillable();
    $over = ($budget ?? null) && $latest ? $latest->totalSellPrice() - (float) $budget : 0;
    $closed = in_array($trip->status, [\App\Enums\TripStatus::Cancelled, \App\Enums\TripStatus::Completed], true);
    $next = $journey['next']['label'];
    $canQuote = ! $closed && ! $trip->quotation && $next !== 'Create quotation';
    $canBook = ! $closed && $live->isEmpty() && $next !== 'Create booking';
    $bookLabel = $trip->bookings->isNotEmpty() ? 'Book again' : ($latest ? 'Book without waiting' : 'Book without a quotation');
    $counts = collect([
        $versions->count() ? $versions->count().' '.Str::plural('quotation version', $versions->count()) : null,
        $trip->bookings->count() ? $trip->bookings->count().' '.Str::plural('booking', $trip->bookings->count()) : null,
    ])->filter();
@endphp

<section class="dash-panel is-money" id="price" aria-labelledby="price-title">
    <x-dash.panel-head id="price-title" icon="payments" title="Price and booking" :sub="$counts->join(', ') ?: null" />

    @if ($counts->isEmpty())
        <p class="dash-none">Not priced or booked yet.</p>
    @else
        <div class="cust-scroll">
            @foreach ($trip->bookings as $booking)
                @php
                    $due = $booking->amountRemaining();
                    [$label, $tone] = match (true) {
                        ! $booking->isBillable() => ['Nothing due', ''],
                        $due > 0 => [number_format($due, 2).' due', 'is-open'],
                        $due < 0 => ['Overpaid by '.number_format(abs($due), 2), 'is-open'],
                        $booking->totalCharged() <= 0 => ['No price yet', ''],
                        default => ['Paid in full', 'is-ok'],
                    };
                @endphp
                <a href="{{ route('bookings.show', $booking) }}" class="price-row">
                    <span class="ix-tag hue-blue">Booking</span>
                    <x-status-badge :color="$booking->status->badgeColor()" :label="$booking->status->label()" />
                    <b class="bk-amount">{{ number_format($booking->totalCharged(), 2) }}</b>
                    <span class="price-note">Booking #{{ $booking->number }}, {{ $booking->created_at->format('j M Y') }}</span>
                    <span class="price-due {{ $tone }}">{{ $label }}</span>
                </a>
            @endforeach
            @foreach ($versions as $version)
                <a href="{{ route('quotation-versions.show', $version) }}" class="price-row" @if (($viewing ?? null) === $version->id) aria-current="page" @endif>
                    <span class="ix-tag hue-purple">Quotation V{{ $version->version_number }}</span>
                    <x-status-badge :color="$version->isExpired() ? 'red' : $version->status->badgeColor()" :label="$version->isExpired() ? 'Expired' : $version->status->label()" />
                    <b class="bk-amount">{{ number_format($version->totalSellPrice(), 2) }}</b>
                    <span class="price-note">{{ $version->sent_at ? 'Sent '.$version->sent_at->format('j M Y') : 'Made '.$version->created_at->format('j M Y').', not sent' }}</span>
                    @if ($version->isChangeWanted())
                        <span class="price-due is-open">Change asked for</span>
                    @elseif ($version->valid_until && $version->status === \App\Enums\QuotationVersionStatus::Sent)
                        <span class="price-due {{ $version->isExpired() ? 'is-open' : '' }}">Valid until {{ $version->valid_until->format('j M') }}</span>
                    @endif
                </a>
            @endforeach
        </div>
        @if ($over > 0)
            <p class="cust-refund">V{{ $latest->version_number }} is {{ number_format($over, 2) }} more than their budget of {{ number_format($budget, 2) }}.</p>
        @endif
    @endif

    @if ($canQuote || $canBook)
        <div class="bk-foot cust-links">
            @if ($canQuote)
                <form method="POST" action="{{ route('trips.quotation.store', $trip) }}">
                    @csrf
                    <button type="submit" class="bk-btn is-small">Create quotation</button>
                </form>
            @endif
            @if ($canBook && ! $accepted && $trip->enquiry)
                <a href="{{ route('enquiries.book', $trip->enquiry) }}" class="bk-btn is-small">{{ $bookLabel }}</a>
            @elseif ($canBook)
                <form method="POST" action="{{ $accepted ? route('quotation-versions.booking.store', $accepted) : route('bookings.store') }}">
                    @csrf
                    @unless ($accepted)
                        <input type="hidden" name="customer_id" value="{{ $trip->customer_id }}">
                        <input type="hidden" name="trip_id" value="{{ $trip->id }}">
                    @endunless
                    <button type="submit" class="bk-btn is-small">{{ $bookLabel }}</button>
                </form>
            @endif
        </div>
    @endif
</section>
