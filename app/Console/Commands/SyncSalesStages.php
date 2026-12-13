<?php

namespace App\Console\Commands;

use App\Enums\EnquiryStatus;
use App\Enums\LeadStatus;
use App\Models\Enquiry;
use App\Models\Lead;
use App\Services\SalesStageService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * One-time correction for records saved before statuses followed bookings.
 * Shows what would change; nothing is written without --apply.
 */
#[Signature('app:sync-sales-stages {--apply : Save the changes}')]
#[Description('Correct enquiry and lead statuses from their trips, quotations and bookings')]
class SyncSalesStages extends Command
{
    public function handle(SalesStageService $sales): int
    {
        $enquiries = Enquiry::query()->pluck('status', 'id');
        $leads = Lead::query()->pluck('status', 'id');

        DB::beginTransaction();

        // A hand-picked Lost or Cancelled is only overruled by a live booking.
        Enquiry::query()->with('trip.bookings')->has('trip')->get()->each(function (Enquiry $enquiry) use ($sales) {
            $booked = $enquiry->trip->bookings->contains(fn ($booking) => $booking->status->value !== 'cancelled');

            if ($booked || $enquiry->status === EnquiryStatus::Confirmed) {
                $sales->bookingChanged($enquiry->trip);
            } elseif ($enquiry->status === EnquiryStatus::New) {
                $sales->tripPlanned($enquiry->trip);
            }
        });

        Lead::query()->whereNotNull('converted_at')->where('status', '!=', LeadStatus::Lost)->get()->each($sales->syncLead(...));

        $rows = [
            ...$this->changes('Enquiry', $enquiries, Enquiry::query()->pluck('status', 'id')),
            ...$this->changes('Lead', $leads, Lead::query()->pluck('status', 'id')),
        ];

        $this->option('apply') ? DB::commit() : DB::rollBack();

        $this->table(['Record', 'From', 'To'], $rows);
        $this->info(count($rows).' '.($this->option('apply') ? 'corrected.' : 'would change. Run again with --apply to save.'));

        return self::SUCCESS;
    }

    private function changes(string $type, $before, $after): array
    {
        return $after->filter(fn ($status, $id) => $status !== $before[$id])
            ->map(fn ($status, $id) => ["{$type} #{$id}", $before[$id]->label(), $status->label()])
            ->values()->all();
    }
}
