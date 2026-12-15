{{-- One trip in a customer's history. Expects $trip (see CustomerHistoryService::trips) and $stage. --}}
@php
    $live = $trip->bookings->filter->isBillable();
    $items = $live->flatMap->items->where('status', '!=', \App\Enums\BookingItemStatus::Cancelled);
    $suppliers = $items->map(fn ($item) => $item->supplier?->name ?? $item->supplier_name_snapshot)->filter()->unique()->values();
    $value = $live->sum(fn ($booking) => $booking->totalCharged());
    $owes = $live->sum(fn ($booking) => max(0, $booking->amountRemaining()));
    $paid = $live->sum(fn ($booking) => $booking->totalPaid());
    $days = $trip->start_date && $trip->end_date ? (int) $trip->start_date->diffInDays($trip->end_date) + 1 : null;
    $versions = $trip->quotation?->versions ?? collect();
    $reason = $trip->bookings->reject->isBillable()->pluck('cancellation_reason')->filter()->first();
    $hasMore = $items->isNotEmpty() || $trip->travellers->isNotEmpty() || $trip->itinerary || $versions->isNotEmpty();
@endphp
<article class="cust-trip is-{{ $stage }}">
    <div class="cust-date">
        @if ($trip->start_date)
            <b>{{ $trip->start_date->format('j') }}</b><span>{{ $trip->start_date->format('M Y') }}</span>
        @else
            <span>No dates</span>
        @endif
    </div>
    <div class="cust-trip-main">
        <a href="{{ route('trips.show', $trip) }}" class="ix-place">{{ $trip->destination }}</a>
        <span class="desk-context">
            {{ collect([
                $trip->start_date && $trip->end_date ? $trip->start_date->format('j M').' to '.$trip->end_date->format('j M Y') : null,
                $days ? $days.' '.Str::plural('day', $days) : null,
                $trip->travellers_count ? $trip->travellers_count.' '.Str::plural('traveller', $trip->travellers_count) : null,
            ])->filter()->join(' · ') ?: 'Dates not set' }}
        </span>
        @if ($suppliers->isNotEmpty())
            <span class="desk-context">With {{ $suppliers->take(3)->join(', ') }}{{ $suppliers->count() > 3 ? ' and '.($suppliers->count() - 3).' more' : '' }}</span>
        @endif
        @if ($stage === 'dropped')
            <span class="desk-context">{{ $trip->bookings->isEmpty() && $trip->status !== \App\Enums\TripStatus::Cancelled ? 'Dates passed without a booking' : 'Cancelled'.($reason ? ': '.$reason : '') }}</span>
        @endif
    </div>
    <div class="cust-trip-money">
        @if ($live->isEmpty())
            <span class="desk-context">{{ $trip->bookings->isEmpty() ? 'No booking' : 'Nothing due' }}</span>
        @elseif ($value <= 0)
            <span class="desk-relative">No price yet</span>
            @if ($paid > 0) <span class="desk-context">{{ number_format($paid, 0) }} paid</span> @endif
        @else
            <b>{{ number_format($value, 0) }}</b>
            @if ($owes > 0) <span class="is-open">{{ number_format($owes, 0) }} due</span> @else <span class="is-ok">Paid in full</span> @endif
        @endif
    </div>
    <div class="cust-foot">
        @foreach ($trip->bookings as $booking)
        <a href="{{ route('bookings.show', $booking) }}" class="bk-btn is-small">Booking #{{ $booking->number }}{{ $booking->isBillable() ? '' : ', cancelled' }}</a>
        @endforeach
        @if ($trip->bookings->isEmpty() && $stage !== 'dropped') <span class="ix-tag hue-amber">Not booked yet</span> @endif
    @if ($hasMore)
        <details class="bk-fold cust-more">
            <summary class="bk-btn is-small" aria-label="Details of the {{ $trip->destination }} trip">See details</summary>
            <div class="cust-more-body">
                @if ($items->isNotEmpty())
                    <div>
                        <h5>What you arranged</h5>
                        <ul>
                            @foreach ($items->sortBy('start_at') as $item)
                                <li>
                                    <span><b>{{ $item->description }}</b>
                                        <small>{{ collect([$item->supplier?->name ?? $item->supplier_name_snapshot, $item->start_at?->format('j M Y')])->filter()->join(' · ') ?: 'No supplier yet' }}</small></span>
                                    <span>{{ $item->sell_price !== null ? number_format($item->sell_price, 0) : 'Not priced' }}</span>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @endif
                @if ($trip->travellers->isNotEmpty())
                    <div><h5>Travellers</h5><p>{{ $trip->travellers->pluck('name')->join(', ') }}</p></div>
                @endif
                @if ($trip->itinerary || $versions->isNotEmpty())
                    <div>
                        <h5>Documents</h5>
                        <p class="cust-links">
                            @if ($trip->itinerary) <a href="{{ route('trips.itinerary.print', $trip) }}" target="_blank" rel="noopener" class="bk-btn is-small">Itinerary</a> @endif
                            @foreach ($versions as $version)
                                <a href="{{ route('quotation-versions.show', $version) }}" class="bk-btn is-small">Quotation V{{ $version->version_number }}</a>
                            @endforeach
                        </p>
                    </div>
                @endif
            </div>
        </details>
    @endif
    </div>
</article>
