<?php

namespace App\Support;

use App\Enums\BookingItemStatus;
use App\Enums\QuotationLineCategory;
use App\Enums\SupplierType;
use App\Models\Booking;
use App\Models\Supplier;
use App\Services\BookingNextSteps;
use Spatie\Activitylog\Models\Activity;

/**
 * Everything the trip page needs to arrange a booking: its services,
 * money, suppliers and the next step. A booked trip is arranged on its
 * own page, so this is the one place that data is gathered.
 */
class BookingWorkspace
{
    public function __construct(private BookingNextSteps $nextSteps) {}

    public function for(Booking $booking): array
    {
        $booking->load([
            'customer', 'trip.travellers', 'trip.itinerary.days.items', 'trip.enquiry.hotels', 'owner',
            'acceptedQuotationVersion.lineItems',
            'items.supplier', 'items.supplierPayments',
            'checklistItems.doneBy',
            'payments', 'refunds', 'instalments', 'invoices', 'company',
        ]);

        // Grouped once here, not per service, so the supplier lists can put
        // suppliers at the trip's destination first without a query each.
        $destination = $booking->trip->destination;
        $allSuppliers = Supplier::where('is_active', true)->orderBy('name')->get();
        $matchingSuppliers = $allSuppliers->filter(fn (Supplier $s) => $s->matchesDestination($destination))->values();
        $otherSuppliers = $allSuppliers->filter(fn (Supplier $s) => $s->operating_location !== null && ! $s->matchesDestination($destination))->values();
        $unspecifiedSuppliers = $allSuppliers->filter(fn (Supplier $s) => $s->operating_location === null)->values();

        // Activity of the booking and of its trip, in one history.
        $activities = Activity::query()
            ->where(fn ($query) => $query->whereMorphedTo('subject', $booking)->orWhereMorphedTo('subject', $booking->trip))
            ->with('causer')->latest()->latest('id');

        return [
            'booking' => $booking,
            'trip' => $booking->trip,
            'next' => $this->nextSteps->for($booking),
            'activityTotal' => (clone $activities)->count(),
            'activities' => $activities->limit(20)->get(),
            'destination' => $destination,
            'allSuppliers' => $allSuppliers,
            'matchingSuppliers' => $matchingSuppliers,
            'otherSuppliers' => $otherSuppliers,
            'unspecifiedSuppliers' => $unspecifiedSuppliers,
            'hotels' => $matchingSuppliers->concat($unspecifiedSuppliers)->concat($otherSuppliers)->where('type', SupplierType::Hotel),
            // A cab is often arranged by the hotel the customer stays at.
            'bookingHotels' => $booking->items
                ->where('category', QuotationLineCategory::Hotel)->where('status', '!=', BookingItemStatus::Cancelled)
                ->pluck('supplier')->filter()->unique('id')->values(),
        ];
    }
}
