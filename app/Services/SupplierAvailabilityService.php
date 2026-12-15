<?php

namespace App\Services;

use App\Enums\SupplierAvailabilityType;
use App\Models\BookingItem;
use App\Models\Supplier;
use App\Models\SupplierAvailability;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * What the team knows about a supplier on given dates.
 *
 * Suppliers are only called when a customer asks, so nobody records that a
 * hotel is free. What gets recorded is the "no": sold out, on leave, closed.
 * Several bookings with one supplier on one date are normal (one hotel, many
 * rooms), so existing bookings are information, never a clash. A recorded
 * "no" is a warning, never a block: rooms do free up.
 *
 * Statuses: "unavailable" (marked not available), "booked" (on one of our
 * trips, can usually take more), "open" (nothing noted, ask them).
 */
class SupplierAvailabilityService
{
    /**
     * Both ends of the range count, and any overlap counts.
     *
     * @param  Collection<int, Supplier>  $suppliers
     * @return Collection<int, array{status: string, bookings: int, notice: ?SupplierAvailability}> keyed by supplier id
     */
    public function onDates(Collection $suppliers, Carbon $start, Carbon $end, ?int $excludeItemId = null): Collection
    {
        $ids = $suppliers->pluck('id');

        $bookings = BookingItem::query()
            ->onDates($start, $end)
            ->whereIn('supplier_id', $ids)
            ->when($excludeItemId, fn ($query) => $query->whereKeyNot($excludeItemId))
            ->groupBy('supplier_id')
            ->selectRaw('supplier_id, count(distinct booking_id) as aggregate')
            ->toBase()
            ->pluck('aggregate', 'supplier_id');

        $notices = SupplierAvailability::query()
            ->notAvailable($start, $end)
            ->whereIn('supplier_id', $ids)
            ->with('createdBy')
            ->orderBy('starts_on')
            ->get()
            ->groupBy('supplier_id');

        return $suppliers->mapWithKeys(function (Supplier $supplier) use ($bookings, $notices) {
            $count = (int) ($bookings[$supplier->id] ?? 0);
            $notice = $notices->get($supplier->id)?->first();

            return [$supplier->id => [
                'status' => match (true) {
                    $notice !== null => 'unavailable',
                    $count > 0 => 'booked',
                    default => 'open',
                },
                'bookings' => $count,
                'notice' => $notice,
            ]];
        });
    }

    /** The call sheet for a trip: the supplier list for that place on those dates. */
    public function searchUrl(string $destination, Carbon $start, ?Carbon $end): string
    {
        $wanted = mb_strtolower(trim($destination));

        return route('suppliers.index', array_filter([
            'location' => Supplier::query()->whereNotNull('operating_location')->distinct()->pluck('operating_location')
                ->first(fn (string $place) => mb_strtolower(trim($place)) === $wanted),
            'available_from' => $start->toDateString(),
            'available_to' => $end?->toDateString(),
        ]));
    }

    /**
     * True when a saved service already holds this supplier for all of these
     * dates. "Sold out" recorded after we got our rooms says nothing about
     * the rooms we already have.
     */
    public function alreadyHeldBy(?BookingItem $item, int $supplierId, Carbon $start, Carbon $end): bool
    {
        return $item !== null
            && $item->supplier_id === $supplierId
            && $item->start_at !== null
            && $start->toDateString() >= $item->start_at->toDateString()
            && $end->toDateString() <= ($item->end_at ?? $item->start_at)->toDateString();
    }

    /**
     * The "not available" note staff should hear about before using this
     * supplier on these dates, or null. It never stops a save: they may have
     * just been told a room is free.
     */
    public function noticeFor(?Supplier $supplier, ?Carbon $start, ?Carbon $end, ?BookingItem $item = null): ?SupplierAvailability
    {
        if (! $supplier || ! $start || $this->alreadyHeldBy($item, $supplier->id, $start, $end ?? $start)) {
            return null;
        }

        return $this->onDates(collect([$supplier]), $start, $end ?? $start)[$supplier->id]['notice'];
    }

    /** What a service keeps on record when it was taken against such a note. */
    public function overrideRecord(?SupplierAvailability $notice, ?int $userId): array
    {
        return [
            'conflict_overridden_by' => $notice ? $userId : null,
            'conflict_overridden_at' => $notice ? now() : null,
            'conflict_override_reason' => $notice ? Str::limit('Marked not available: '.$notice->summary(), 250) : null,
        ];
    }

    /** Record a "no". Hearing the same thing again refreshes the note instead of adding a copy. */
    public function markNotAvailable(Supplier $supplier, array $data, int $userId): SupplierAvailability
    {
        $startsOn = Carbon::parse($data['starts_on'])->toDateString();
        $endsOn = Carbon::parse($data['ends_on'] ?? $startsOn)->toDateString();

        $notice = $supplier->availabilities()
            ->where('type', SupplierAvailabilityType::Unavailable)
            ->whereDate('starts_on', $startsOn)
            ->whereDate('ends_on', $endsOn)
            ->first() ?? $supplier->availabilities()->make([
                'type' => SupplierAvailabilityType::Unavailable, 'starts_on' => $startsOn, 'ends_on' => $endsOn,
            ]);

        $notice->fill([
            'reason' => $data['reason'] ?? $notice->reason,
            'confirmed_at' => now(),
            'created_by' => $userId,
        ])->save();

        return $notice;
    }
}
