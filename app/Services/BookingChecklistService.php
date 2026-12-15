<?php

namespace App\Services;

use App\Enums\BookingItemStatus;
use App\Enums\BookingStatus;
use App\Enums\ChecklistPhase;
use App\Enums\QuotationLineCategory;
use App\Models\Booking;
use Illuminate\Support\Facades\DB;

/**
 * Reminders for what nothing else on the booking tracks, like the hotel
 * check-in on the day. Confirming services and collecting money are worked
 * out from the booking itself (see BookingNextSteps), so they are not here.
 *
 * Only reminders that fit the booking are added: no pickup without a cab, no
 * check-in without a hotel. A service added later brings its own reminder.
 */
class BookingChecklistService
{
    /**
     * @return array<int, array{label: string, phase: ChecklistPhase, when: callable(Booking): bool}>
     */
    public function defaults(): array
    {
        $has = fn (QuotationLineCategory $category) => fn (Booking $booking) => $booking->items()
            ->where('category', $category)->where('status', '!=', BookingItemStatus::Cancelled)->exists();

        return [
            // A day plan is optional, so only remind staff to send one that exists.
            ['label' => 'Customer itinerary sent', 'phase' => ChecklistPhase::BeforeTrip,
                'when' => fn (Booking $booking) => (bool) $booking->trip?->itinerary?->days()->whereHas('items')->exists()],
            ['label' => 'Pickup confirmed', 'phase' => ChecklistPhase::DuringTrip, 'when' => $has(QuotationLineCategory::Transport)],
            ['label' => 'Hotel check-in confirmed', 'phase' => ChecklistPhase::DuringTrip, 'when' => $has(QuotationLineCategory::Hotel)],
            ['label' => 'Supplier balances reviewed', 'phase' => ChecklistPhase::AfterTrip,
                'when' => fn (Booking $booking) => $booking->items()->whereNotNull('supplier_id')->exists()],
            ['label' => 'Customer feedback requested', 'phase' => ChecklistPhase::AfterTrip, 'when' => fn () => true],
        ];
    }

    /** @var array<int, true> bookings with a sync already waiting for the save to finish */
    private static array $waiting = [];

    /** After a service is saved. Many services saved together check the booking once. */
    public function syncLater(int $bookingId): void
    {
        if (isset(self::$waiting[$bookingId])) {
            return;
        }

        self::$waiting[$bookingId] = true;

        DB::afterCommit(function () use ($bookingId) {
            if ($booking = Booking::withoutGlobalScopes()->find($bookingId)) {
                $this->sync($booking);
            }

            unset(self::$waiting[$bookingId]);
        });
    }

    public function seedDefaults(Booking $booking): void
    {
        $this->sync($booking);
    }

    /** Adds the reminders this booking now needs. Never removes one: staff may have ticked or kept it. */
    public function sync(Booking $booking): void
    {
        unset(self::$waiting[$booking->id]);

        if (in_array($booking->status, [BookingStatus::Completed, BookingStatus::Cancelled], true)) {
            return;
        }

        $present = $booking->checklistItems()->pluck('label');

        foreach ($this->defaults() as $index => $item) {
            if (! $present->contains($item['label']) && ($item['when'])($booking)) {
                $booking->checklistItems()->make([
                    'label' => $item['label'],
                    'phase' => $item['phase'],
                    'sort_order' => $index,
                ])->forceFill(['company_id' => $booking->company_id])->save();
            }
        }
    }
}
