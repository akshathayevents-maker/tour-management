<?php

namespace App\Console\Commands;

use App\Models\Company;
use App\Models\TripDocument;
use Illuminate\Console\Command;

/**
 * Deletes trip files for companies that chose to keep them only for a
 * while after the trip ends. Trips without dates are never touched.
 */
class PruneTripDocuments extends Command
{
    protected $signature = 'documents:prune {--dry-run : Only count what would be deleted}';

    protected $description = 'Delete trip documents past each company\'s chosen keeping time';

    public function handle(): int
    {
        $total = 0;

        Company::query()->whereNotNull('document_retention_days')->each(function (Company $company) use (&$total) {
            $before = now()->subDays($company->document_retention_days)->toDateString();

            $documents = TripDocument::withoutGlobalScopes()
                ->where('company_id', $company->id)
                ->whereHas('trip', fn ($trip) => $trip->withoutGlobalScopes()
                    ->whereRaw('coalesce(end_date, start_date) < ?', [$before]));

            $count = (clone $documents)->count();
            $total += $count;

            if ($count && ! $this->option('dry-run')) {
                // One by one, so each file leaves the disk with its record.
                $documents->lazyById()->each(fn (TripDocument $document) => $document->delete());
            }
        });

        $this->info(($this->option('dry-run') ? 'Would delete ' : 'Deleted ').$total.' '.str('document')->plural($total).'.');

        return self::SUCCESS;
    }
}
