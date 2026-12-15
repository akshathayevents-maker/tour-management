<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * "Hotel confirmation", "Customer payment check" and the like were ticked by
 * hand, so they could say done while the hotel was still pending. The booking
 * page now works these out from the services and payments themselves.
 * Reminders that never applied (a pickup on a booking with no cab) go too,
 * unless someone already ticked them.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('booking_checklist_items')
            ->whereIn('label', ['Hotel confirmation', 'Transport confirmation', 'Activity confirmation', 'Customer payment check', 'Trip completed'])
            ->delete();

        foreach (['Pickup confirmed' => 'transport', 'Hotel check-in confirmed' => 'hotel'] as $label => $category) {
            DB::table('booking_checklist_items')
                ->where('label', $label)
                ->whereNull('done_at')
                ->whereNotExists(fn ($query) => $query->from('booking_items')
                    ->whereColumn('booking_items.booking_id', 'booking_checklist_items.booking_id')
                    ->where('category', $category)
                    ->where('status', '!=', 'cancelled'))
                ->delete();
        }
    }

    public function down(): void
    {
        // The removed reminders are worked out from the booking; nothing to bring back.
    }
};
