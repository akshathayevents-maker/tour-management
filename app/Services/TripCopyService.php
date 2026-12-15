<?php

namespace App\Services;

use App\Enums\BookingItemStatus;
use App\Models\QuotationVersion;
use App\Models\Trip;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Starts a new trip from one that was planned before. The day plan and the
 * prices are copied, never shared, so changing either trip leaves the other
 * alone. Nothing about the earlier customer comes along: no traveller names,
 * payments, suppliers, confirmation numbers or service notes.
 */
class TripCopyService
{
    public function __construct(private QuotationVersionService $quotations, private SalesStageService $sales) {}

    /**
     * What the customer was really charged for: the live booking, or else the
     * accepted quotation, or else the latest one.
     *
     * @return Collection<int, array{description: string, category: mixed, sell_price: ?string, cost: ?string}>
     */
    public function services(Trip $trip): Collection
    {
        $items = $trip->bookings->filter->isBillable()->flatMap->items
            ->where('status', '!=', BookingItemStatus::Cancelled);

        if ($items->isEmpty()) {
            $items = $this->quotedVersion($trip)?->lineItems ?? collect();
        }

        return $items->toBase()->map(fn ($item) => $item->only(['description', 'category', 'sell_price', 'cost']))->values();
    }

    /** @param array<string, mixed> $details Customer, destination, dates and travellers of the new trip. */
    public function copy(Trip $from, array $details, bool $withPlan, bool $withPrices): Trip
    {
        return DB::transaction(function () use ($from, $details, $withPlan, $withPrices) {
            $trip = Trip::create($details);

            if ($withPlan) {
                $this->copyPlan($from, $trip);
            }
            if ($withPrices) {
                $this->copyPrices($from, $trip);
            }

            $this->sales->tripPlanned($trip);

            return $trip;
        });
    }

    private function copyPlan(Trip $from, Trip $to): void
    {
        if (! $from->itinerary || $from->itinerary->days->isEmpty()) {
            return;
        }

        $itinerary = $to->itinerary()->create(['notes' => $from->itinerary->notes]);

        foreach ($from->itinerary->days as $day) {
            // No date: each day then follows the new trip's start date.
            $newDay = $itinerary->days()->create($day->only(['day_number', 'destination', 'notes', 'source_itinerary_template_day_id']));

            foreach ($day->items as $item) {
                $newDay->items()->create($item->only(['title', 'time', 'notes', 'sort_order']));
            }
        }
    }

    /** A draft, so the prices are checked before anyone sees them. */
    private function copyPrices(Trip $from, Trip $to): void
    {
        $services = $this->services($from);

        if ($services->isEmpty()) {
            return;
        }

        $version = $this->quotations->createFirstVersion($to->quotation()->create());
        if ($terms = $this->quotedVersion($from)?->terms) {
            $version->update(['terms' => $terms]);
        }

        foreach ($services as $order => $service) {
            $version->lineItems()->create([...$service, 'sell_price' => $service['sell_price'] ?? 0, 'sort_order' => $order]);
        }

        activity()->performedOn($version)->causedBy(auth()->user())->log("Quotation V1 created with the prices of trip #{$from->number}.");
    }

    private function quotedVersion(Trip $trip): ?QuotationVersion
    {
        return $trip->quotation?->acceptedVersion() ?? $trip->quotation?->latestVersion();
    }
}
