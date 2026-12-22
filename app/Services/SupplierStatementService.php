<?php

namespace App\Services;

use App\Enums\BookingItemStatus;
use App\Models\BookingItem;
use App\Models\Supplier;
use Illuminate\Support\Collection;

/**
 * What one supplier charged you, what you paid and what is still owed,
 * across every trip. Customer prices and contact details never appear:
 * the statement is meant to be sent to the supplier.
 */
class SupplierStatementService
{
    /** @return array{rows: Collection, charged: float, paid: float, left: float, unknown: int} */
    public function for(Supplier $supplier, bool $everything = false): array
    {
        $items = $supplier->bookingItems()
            ->with(['booking.trip.travellers', 'booking.customer', 'supplierPayments'])
            ->get()
            // Cancelled work counts only when money already went to them.
            ->filter(fn (BookingItem $item) => $this->live($item) || $item->totalPaidToSupplier() > 0);

        $rows = $items->map(function (BookingItem $item) {
            $live = $this->live($item);
            $paid = $item->totalPaidToSupplier();
            $charged = $live ? $item->cost : null;

            return [
                'item' => $item,
                'date' => $item->start_at ?? $item->booking->trip?->start_date,
                'service' => $item->description,
                'place' => $item->booking->trip?->destination,
                'guest' => $item->status === BookingItemStatus::Confirmed
                    ? ($item->booking->trip?->travellers->firstWhere('is_lead', true)?->name ?? $item->booking->customer?->name)
                    : null,
                'reference' => $item->confirmation_number,
                'booking' => $item->booking->number,
                'cancelled' => ! $live,
                'charged' => $charged === null ? null : (float) $charged,
                'paid' => $paid,
                'left' => $charged === null ? null : round((float) $charged - $paid, 2),
            ];
        })->sortBy(fn (array $row) => [$row['date']?->timestamp ?? PHP_INT_MAX, $row['item']->id])->values();

        // Open: still owed, amount not agreed, or paid for work that was then cancelled.
        $open = $rows->filter(fn (array $row) => match (true) {
            $row['cancelled'] => $row['paid'] > 0,
            $row['left'] === null => true,
            default => abs($row['left']) >= 0.01,
        });
        $live = $rows->reject(fn (array $row) => $row['cancelled']);

        return [
            'rows' => $everything ? $rows : $open,
            'all' => $rows->count(),
            'charged' => (float) $live->sum('charged'),
            'paid' => (float) $rows->sum('paid'),
            'left' => (float) $live->sum(fn (array $row) => max(0, $row['left'] ?? 0)),
            'unknown' => $live->whereNull('charged')->count(),
        ];
    }

    private function live(BookingItem $item): bool
    {
        return $item->status !== BookingItemStatus::Cancelled && $item->booking->isBillable();
    }
}
