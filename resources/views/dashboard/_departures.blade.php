{{-- Departures board: is each confirmed trip ready to leave? --}}
@php $shown = $departures['bookings']->count(); @endphp

<section class="dash-panel is-departures" aria-labelledby="departures-title">
    <x-dash.panel-head id="departures-title" icon="departures" title="Departures" sub="Is each trip ready to leave?">
        @if ($departures['total'] > $shown)
            <span class="desk-hint">Showing {{ $shown }} of {{ $departures['total'] }}</span>
        @endif
        <a href="{{ route('supplier-calendar') }}" class="dash-link">Open calendar</a>
    </x-dash.panel-head>

    <div class="{{ $shown ? 'dep-grid' : '' }}">
        @forelse ($departures['bookings'] as $booking)
            @php
                $trip = $booking->trip;
                $days = (int) now()->startOfDay()->diffInDays($trip->start_date->copy()->startOfDay(), false);
                $services = $booking->items->reject(fn ($i) => $i->status === \App\Enums\BookingItemStatus::Cancelled);
                $confirmed = $services->filter(fn ($i) => $i->status === \App\Enums\BookingItemStatus::Confirmed)->count();
                $prep = $booking->checklistItems->where('phase', \App\Enums\ChecklistPhase::BeforeTrip);
                $prepDone = $prep->filter->isDone()->count();
                $value = $booking->totalSellPrice();
                $due = $booking->amountRemaining();
                $paidPct = $value > 0 ? (int) max(0, min(100, floor($booking->totalPaid() / $value * 100))) : 0;
            @endphp
            <a href="{{ route('bookings.show', $booking) }}" class="dep-card">
                <span class="dep-top">
                    <span class="dep-date">
                        <span class="dep-day">{{ $trip->start_date->format('j') }}</span>
                        <span class="dep-month">{{ $trip->start_date->format($trip->start_date->isCurrentYear() ? 'M' : 'M y') }}</span>
                    </span>
                    <span class="dep-trip">
                        <span class="dep-destination">{{ $trip->destination }}</span>
                        <span class="dep-who">{{ $booking->customer->name }}@if ($trip->travellers_count) &middot; {{ $trip->travellers_count }} {{ Str::plural('traveller', $trip->travellers_count) }}@endif</span>
                    </span>
                    <span class="dep-countdown {{ $days < 0 ? 'is-live' : ($days <= 7 ? 'is-near' : '') }}">
                        {{ match (true) { $days < 0 => 'Travelling now', $days === 0 => 'Leaves today', $days === 1 => 'Tomorrow', default => "In {$days} days" } }}
                    </span>
                </span>
                <span class="dep-checks">
                    <span class="dep-check {{ $trip->itinerary ? 'is-ok' : 'is-open' }}">
                        <span class="dep-label">Itinerary</span>
                        <span class="dep-value">{{ $trip->itinerary ? 'Ready' : 'Not started' }}</span>
                    </span>
                    <span class="dep-check {{ $services->isEmpty() ? '' : ($confirmed === $services->count() ? 'is-ok' : 'is-open') }}">
                        <span class="dep-label">Services</span>
                        <span class="dep-value">{{ $services->isEmpty() ? 'None added' : "{$confirmed} of {$services->count()} confirmed" }}</span>
                    </span>
                    <span class="dep-check {{ $prep->isEmpty() ? '' : ($prepDone === $prep->count() ? 'is-ok' : 'is-open') }}">
                        <span class="dep-label">Checklist</span>
                        <span class="dep-value">{{ $prep->isEmpty() ? 'None added' : "{$prepDone} of {$prep->count()} done" }}</span>
                    </span>
                    <span class="dep-check {{ $value <= 0 ? '' : ($due > 0 ? 'is-open' : 'is-ok') }}">
                        <span class="dep-label">Payment</span>
                        <span class="dep-value">{{ $value <= 0 ? 'Not priced' : ($due > 0 ? number_format($due, 0).' due' : 'Paid in full') }}</span>
                        @if ($value > 0 && $due > 0)
                            <span class="dep-bar" role="img" aria-label="{{ $paidPct }}% paid"><span style="width: {{ $paidPct }}%"></span></span>
                        @endif
                    </span>
                </span>
            </a>
        @empty
            <p class="dash-none">No departures scheduled. Confirmed bookings with a travel date appear here.</p>
        @endforelse
    </div>
</section>
