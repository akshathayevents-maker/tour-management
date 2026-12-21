<?php

namespace App\Services;

use App\Enums\QuotationLineCategory;
use App\Enums\TransportNeed;
use App\Models\Booking;
use App\Models\Enquiry;
use App\Models\QuotationVersion;
use App\Models\Supplier;
use App\Models\Trip;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Owns Booking creation from every entry point (accepted quotation, enquiry,
 * or direct/manual) so checklist seeding always happens exactly once, in
 * one place, regardless of how the booking came to exist.
 */
class BookingService
{
    public function __construct(
        private BookingChecklistService $checklist,
        private SalesStageService $sales,
        private SupplierAvailabilityService $availability,
    ) {}

    public function createFromQuotationVersion(QuotationVersion $version): Booking
    {
        return DB::transaction(function () use ($version) {
            $trip = $version->quotation->trip;

            $booking = Booking::create([
                'customer_id' => $trip->customer_id,
                'trip_id' => $trip->id,
                'accepted_quotation_version_id' => $version->id,
            ]);

            // One-time snapshot copy, not a live link: each quotation line
            // item becomes its own independent BookingItem row belonging
            // only to this booking. Mirrors QuotationLineItem's own
            // ordering (sort_order, already applied by the lineItems
            // relation) so the booking's item order matches the quote.
            foreach ($version->lineItems as $lineItem) {
                $booking->items()->create([
                    'description' => $lineItem->description,
                    'category' => $lineItem->category,
                    'sell_price' => $lineItem->sell_price,
                    'cost' => $lineItem->cost,
                ]);
            }

            $this->checklist->seedDefaults($booking);
            $this->sales->bookingChanged($trip);

            return $booking;
        });
    }

    /**
     * The trip, the booking and one service for everything they asked for, in
     * one go. Nothing is confirmed or priced: each service waits for staff.
     * Returns the existing booking when somebody was faster.
     */
    public function createFromEnquiry(Enquiry $enquiry, array $data, array $hotelIds): Booking
    {
        return DB::transaction(function () use ($enquiry, $data, $hotelIds) {
            // Two clicks or two people must not book the same enquiry twice.
            $enquiry = Enquiry::query()->lockForUpdate()->findOrFail($enquiry->id);
            $trip = $enquiry->trip;

            if ($booking = $trip?->bookings()->billable()->first()) {
                return $booking;
            }

            $journey = Arr::only($data, ['destination', 'start_date', 'end_date', 'travellers_count']);

            if ($trip) {
                $trip->update($journey);
            } else {
                $trip = Trip::create([...$journey, 'customer_id' => $enquiry->customer_id, 'enquiry_id' => $enquiry->id]);
                activity()->performedOn($trip)->causedBy(auth()->user())->log("Trip to \"{$trip->destination}\" created.");
            }

            $booking = $this->createDirect($trip);
            $this->addHotels($booking, $trip, $data, $hotelIds);
            $this->addRides($booking, $trip, $data['transport_needs'] ?? []);

            activity()->performedOn($booking)->causedBy(auth()->user())->log("Booking created from enquiry #{$enquiry->number}.");

            return $booking;
        });
    }

    private function addHotels(Booking $booking, Trip $trip, array $data, array $hotelIds): void
    {
        $rooms = (int) ($data['rooms'] ?? 0);
        $description = collect(['Hotel stay', $rooms ? $rooms.' '.Str::plural('room', $rooms) : null, $data['meal_plan'] ?? null])->filter()->join(', ');
        $hotels = Supplier::query()->whereKey($hotelIds)->orderBy('name')->get();

        // Rooms were asked for but no hotel is chosen yet: keep that visible.
        if ($hotels->isEmpty() && $rooms) {
            $hotels->push(null);
        }

        // With several hotels nobody has said yet who has them on which nights.
        [$start, $end] = $hotels->count() === 1 ? [$trip->start_date, $trip->end_date] : [null, null];

        foreach ($hotels as $hotel) {
            $booking->items()->create([
                'description' => $description,
                'category' => QuotationLineCategory::Hotel,
                'supplier_id' => $hotel?->id,
                'start_at' => $start,
                'end_at' => $start ? $end : null,
                ...$this->availability->overrideRecord($this->availability->noticeFor($hotel, $start, $end), auth()->id()),
            ]);
        }
    }

    private function addRides(Booking $booking, Trip $trip, array $needs): void
    {
        foreach (TransportNeed::cases() as $need) {
            if (in_array($need->value, $needs, true)) {
                [$start, $end] = $need->datesOn($trip->start_date, $trip->end_date);

                $booking->items()->create([
                    'description' => $need->label(),
                    'category' => QuotationLineCategory::Transport,
                    'start_at' => $start,
                    'end_at' => $end,
                ]);
            }
        }
    }

    public function createDirect(Trip $trip): Booking
    {
        return DB::transaction(function () use ($trip) {
            $booking = Booking::create([
                'customer_id' => $trip->customer_id,
                'trip_id' => $trip->id,
            ]);

            $this->checklist->seedDefaults($booking);
            $this->sales->bookingChanged($trip);

            return $booking;
        });
    }
}
