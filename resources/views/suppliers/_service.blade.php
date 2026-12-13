{{-- One service this supplier gave or will give. Expects $item and $stage (see SupplierController::servicesByStage). --}}
@php
    $trip = $item->booking->trip;
    $start = $item->start_at ?? $trip?->start_date;
    $end = $item->start_at ? $item->end_at : $trip?->end_date;
    $due = $item->amountPayable();
    $paid = $item->totalPaidToSupplier();
    [$label, $tone] = match (true) {
        $stage === 'dropped' => $paid > 0 ? [number_format($paid, 2).' was paid', 'is-open'] : ['Nothing to pay', ''],
        $due === null => [$paid > 0 ? number_format($paid, 2).' paid, cost not set' : 'Cost not set', ''],
        $due > 0 => [number_format($due, 2).' to pay', 'is-open'],
        $due < 0 => ['Overpaid by '.number_format(abs($due), 2), 'is-open'],
        $item->cost > 0 => ['Paid in full', 'is-ok'],
        default => ['Nothing to pay', ''],
    };
@endphp
<article class="cust-trip is-{{ $stage }}">
    <div class="cust-date">
        @if ($start) <b>{{ $start->format('j') }}</b><span>{{ $start->format('M Y') }}</span> @else <span>No date</span> @endif
    </div>
    <div class="cust-trip-main">
        <a href="{{ route('bookings.show', $item->booking) }}" class="desk-title svc-name">{{ $item->description }}</a>
        <span class="desk-context">{{ collect([
            $item->booking->customer?->name,
            $trip ? Str::ucfirst($trip->destination) : null,
            $start && $end && ! $end->isSameDay($start) ? 'Until '.$end->format('j M') : null,
            $item->confirmation_number ? 'Ref '.$item->confirmation_number : null,
        ])->filter()->join(' · ') }}</span>
        <span class="svc-status">
            <x-status-badge :color="$stage === 'dropped' ? 'slate' : $item->status->badgeColor()" :label="$stage === 'dropped' ? 'Cancelled' : $item->status->label()" />
        </span>
    </div>
    <div class="cust-trip-money">
        @if ($item->cost !== null) <b>{{ number_format($item->cost, 2) }}</b> @endif
        <span class="{{ $tone }}">{{ $label }}</span>
    </div>
</article>
