<?php

namespace App\Services;

use App\Enums\QuotationVersionStatus;
use App\Models\Quotation;
use App\Models\QuotationVersion;
use App\Models\Scopes\CompanyScope;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Owns every quotation-version state transition, so "sent versions are
 * immutable" and "only one accepted version at a time" are enforced in one
 * place instead of scattered checks across controllers.
 */
class QuotationVersionService
{
    public function __construct(private SalesStageService $sales) {}

    /**
     * The very first version for a brand-new quotation, with the company's standard terms.
     */
    public function createFirstVersion(Quotation $quotation): QuotationVersion
    {
        return $quotation->versions()->create([
            'version_number' => 1,
            'status' => QuotationVersionStatus::Draft,
            'terms' => $quotation->company->quotation_terms,
        ]);
    }

    /**
     * Fork a decided (sent/accepted/rejected) version into a new editable
     * draft, copying its line items and terms. The source version is never
     * touched — history stays intact.
     */
    public function createNewVersion(QuotationVersion $version): QuotationVersion
    {
        if ($version->isEditable()) {
            throw new InvalidArgumentException('A new version can only be created from a version that has already been sent.');
        }

        $quotation = $version->quotation;

        if ($quotation->versions->contains(fn ($v) => $v->isEditable())) {
            throw new InvalidArgumentException('This quotation already has an unsent draft version.');
        }

        return DB::transaction(function () use ($version, $quotation) {
            $nextNumber = $quotation->versions->max('version_number') + 1;

            $newVersion = $quotation->versions()->create([
                'version_number' => $nextNumber,
                'status' => QuotationVersionStatus::Draft,
                'valid_until' => $version->valid_until,
                'terms' => $version->terms,
            ]);

            foreach ($version->lineItems as $lineItem) {
                $newVersion->lineItems()->create([
                    'description' => $lineItem->description,
                    'category' => $lineItem->category,
                    'cost' => $lineItem->cost,
                    'sell_price' => $lineItem->sell_price,
                    'sort_order' => $lineItem->sort_order,
                ]);
            }

            return $newVersion;
        });
    }

    public function send(QuotationVersion $version): void
    {
        if (! $version->isEditable()) {
            throw new InvalidArgumentException('Only a draft version can be sent.');
        }

        if ($version->lineItems->isEmpty()) {
            throw new InvalidArgumentException('Add at least one line item before sending.');
        }

        DB::transaction(function () use ($version) {
            $version->update([
                'status' => QuotationVersionStatus::Sent,
                'sent_at' => now(),
            ]);

            $this->sales->quotationSent($version->quotation->trip);
        });
    }

    /**
     * The key of the customer's link, created on first use. Sharing a draft
     * sends it: what the customer can open must no longer change.
     */
    public function share(QuotationVersion $version): string
    {
        if (! in_array($version->status, [QuotationVersionStatus::Draft, QuotationVersionStatus::Sent, QuotationVersionStatus::Accepted], true)) {
            throw new InvalidArgumentException('This version is no longer on offer. Share the latest one instead.');
        }

        if ($version->status !== QuotationVersionStatus::Accepted && $version->valid_until?->copy()->endOfDay()->isPast()) {
            throw new InvalidArgumentException('The valid-until date has passed. '.($version->isEditable() ? 'Change it before sharing.' : 'Create a revision with a new date.'));
        }

        return DB::transaction(function () use ($version) {
            if ($version->isEditable()) {
                $this->send($version);
            }

            if (! $version->share_token) {
                $version->forceFill(['share_token' => Str::random(40)])->save();
            }

            return $version->share_token;
        });
    }

    /**
     * Accept a sent version. If another version on this quotation is
     * currently Accepted (a revision scenario — see createNewVersion()),
     * that version is atomically moved to Superseded rather than blocking
     * the new acceptance, preserving the "at most one Accepted version"
     * invariant without ever leaving two versions Accepted at once.
     *
     * Returns the version that was just superseded, if any, so callers
     * (e.g. activity logging) can reference it — null when there was no
     * prior Accepted version to replace.
     */
    public function accept(QuotationVersion $version): ?QuotationVersion
    {
        if ($version->status !== QuotationVersionStatus::Sent) {
            throw new InvalidArgumentException('Only a sent version can be accepted.');
        }

        if ($version->isExpired()) {
            throw new InvalidArgumentException('This version has expired and can no longer be accepted. Create a new version instead.');
        }

        return DB::transaction(function () use ($version) {
            // Row-locked read-then-write, mirroring the same pattern
            // InvoiceService uses for its numbering race: closes the gap
            // where two concurrent accept() calls could otherwise both
            // observe "no accepted version yet" under READ COMMITTED.
            // Not limited to the reader's company: a customer's link also
            // opens for someone signed in to another one.
            $previousAccepted = QuotationVersion::withoutGlobalScope(CompanyScope::class)
                ->where('quotation_id', $version->quotation_id)
                ->where('status', QuotationVersionStatus::Accepted)
                ->lockForUpdate()
                ->first();

            if ($previousAccepted && $previousAccepted->id !== $version->id) {
                $previousAccepted->update(['status' => QuotationVersionStatus::Superseded]);
            }

            $version->update(['status' => QuotationVersionStatus::Accepted]);

            return $previousAccepted;
        });
    }

    /**
     * The customer accepts on their own link. False when it is no longer open
     * to them, e.g. it expired or staff decided it while they were reading.
     */
    public function acceptByCustomer(QuotationVersion $version): bool
    {
        return $this->answerByCustomer($version, function (QuotationVersion $version) {
            $previous = $this->accept($version);
            $version->forceFill(['customer_accepted_at' => now()])->save();

            $this->logCustomer($version, "Quotation V{$version->version_number} accepted online.");

            if ($previous) {
                $previous->setRelation('quotation', $version->quotation);
                $this->logCustomer($previous, "Quotation V{$previous->version_number} superseded by V{$version->version_number}.");
            }
        });
    }

    /** Asking again replaces the earlier text; the activity keeps every one. */
    public function changeAskedByCustomer(QuotationVersion $version, string $text): bool
    {
        return $this->answerByCustomer($version, function (QuotationVersion $version) use ($text) {
            $version->forceFill(['change_request' => $text, 'change_requested_at' => now()])->save();

            $this->logCustomer($version, "Change to quotation V{$version->version_number} asked for online: {$text}");
        });
    }

    private function answerByCustomer(QuotationVersion $version, Closure $answer): bool
    {
        return DB::transaction(function () use ($version, $answer) {
            // Every version of the quotation, so an answer and a new offer or
            // a second tap cannot cross.
            $versions = QuotationVersion::withoutGlobalScope(CompanyScope::class)
                ->where('quotation_id', $version->quotation_id)
                ->orderByDesc('version_number')
                ->lockForUpdate()
                ->get();

            $fresh = $versions->find($version->id);
            $fresh->setRelation('quotation', $version->quotation->setRelation('versions', $versions));

            if (! $fresh->isOpenForAnswer()) {
                return false;
            }

            $answer($fresh);

            return true;
        });
    }

    /** Named as the customer, even when someone is signed in on this device. */
    private function logCustomer(QuotationVersion $version, string $event): void
    {
        $trip = $version->quotation->trip;

        activity()->performedOn($version)->causedBy($trip->customer)->log($event);
        activity()->performedOn($trip)->causedBy($trip->customer)->log($event);
    }

    public function reject(QuotationVersion $version): void
    {
        if ($version->status !== QuotationVersionStatus::Sent) {
            throw new InvalidArgumentException('Only a sent version can be rejected.');
        }

        $version->update(['status' => QuotationVersionStatus::Rejected]);
    }
}
