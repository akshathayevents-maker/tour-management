<?php

namespace App\Services;

use App\Enums\BookingStatus;
use App\Enums\EnquiryStatus;
use App\Enums\LeadStatus;
use App\Enums\TripStatus;
use App\Models\Booking;
use App\Models\Contact;
use App\Models\Customer;
use App\Models\Enquiry;
use App\Models\Lead;
use App\Models\Trip;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Who looks after what, and handing it to someone else. */
class OwnershipService
{
    public const TYPES = [
        'lead' => Lead::class,
        'customer' => Customer::class,
        'enquiry' => Enquiry::class,
        'trip' => Trip::class,
        'booking' => Booking::class,
        'contact' => Contact::class,
    ];

    /** People work can be given to. */
    public function staff(?int $companyId = null): Collection
    {
        return User::query()
            ->where('company_id', $companyId ?? auth()->user()->company_id)
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name', 'company_id', 'is_active']);
    }

    /**
     * Gives one record to someone. Records that came from it move too, as
     * long as the same person looked after them.
     *
     * @return array<string, int> how many other records moved, by type
     */
    public function assign(Model $record, ?User $owner): array
    {
        $before = $record->owner_id;

        if ($before === $owner?->id) {
            return [];
        }

        return DB::transaction(function () use ($record, $owner, $before) {
            $this->move($record, $owner);
            $moved = [];
            $next = collect([$record]);

            while ($next->isNotEmpty()) {
                $next = $next->flatMap($this->cameFrom(...));

                foreach ($next->filter(fn (Model $child) => $child->owner_id === $before) as $child) {
                    $this->move($child, $owner);
                    $type = array_search($child::class, self::TYPES, true);
                    $moved[$type] = ($moved[$type] ?? 0) + 1;
                }
            }

            return $moved;
        });
    }

    /**
     * Everything still in progress that this person looks after.
     *
     * @return array<string, int>
     */
    public function openWork(User $user): array
    {
        return array_filter(collect(array_keys(self::TYPES))
            ->mapWithKeys(fn (string $type) => [$type => $this->open($type, $user)->count()])->all());
    }

    /** Gives all of one person's open work to someone else. Finished records keep their history. */
    public function handOver(User $from, ?User $to): array
    {
        return DB::transaction(function () use ($from, $to) {
            $moved = $this->openWork($from);

            foreach (array_keys($moved) as $type) {
                $this->open($type, $from)->update(['owner_id' => $to?->id]);
            }

            return $moved;
        });
    }

    /** "2 leads and 1 trip" */
    public function describe(array $counts): string
    {
        return collect($counts)
            ->map(fn (int $count, string $type) => "{$count} ".str($type)->plural($count))
            ->join(', ', ' and ');
    }

    private function move(Model $record, ?User $owner): void
    {
        $record->forceFill(['owner_id' => $owner?->id])->save();

        activity()->performedOn($record)->causedBy(auth()->user())
            ->log($owner ? "{$owner->name} now looks after this." : 'Nobody looks after this now.');
    }

    private function cameFrom(Model $record): Collection
    {
        return match (true) {
            $record instanceof Lead => $record->enquiries()->get()->toBase(),
            $record instanceof Enquiry => Trip::query()->where('enquiry_id', $record->id)->get()->toBase(),
            $record instanceof Trip => $record->bookings()->get()->toBase(),
            default => collect(),
        };
    }

    private function open(string $type, User $user): Builder
    {
        $query = self::TYPES[$type]::query()->where('owner_id', $user->id);

        // A planned call must reach someone even when the record is closed.
        $orPlanned = fn (array $statuses) => $query->where(fn (Builder $q) => $q
            ->whereIn('status', $statuses)
            ->orWhereHas('followUps', fn (Builder $q) => $q->pending()));

        return match ($type) {
            'lead' => $orPlanned([LeadStatus::New, LeadStatus::Contacted, LeadStatus::Qualified, LeadStatus::QuotationSent]),
            'enquiry' => $orPlanned([EnquiryStatus::New, EnquiryStatus::Planning]),
            'trip' => $orPlanned([TripStatus::Planning, TripStatus::Ready]),
            'booking' => $query->where(fn (Builder $q) => $q->where('status', BookingStatus::Confirmed)
                ->orWhere(fn (Builder $q) => $q->billable()->withBalanceDue())),
            'contact' => $query->where('is_active', true),
            default => $query,
        };
    }
}
