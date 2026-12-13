<?php

namespace App\Services;

use App\Models\Traveller;
use App\Models\Trip;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Keeps exactly one lead traveller on any trip that has travellers. */
class TravellerService
{
    public const MAX = 100;

    /** What carries over when someone travels again. */
    public const DETAILS = ['name', 'date_of_birth', 'phone', 'nationality', 'id_type', 'id_number', 'id_expires_on', 'notes'];

    private const SUGGESTIONS = 12;

    /** @param array<int, array<string, mixed>> $people */
    public function add(Trip $trip, array $people): void
    {
        DB::transaction(function () use ($trip, $people) {
            foreach ($people as $person) {
                $trip->travellers()->make($person)->forceFill(['company_id' => $trip->company_id])->save();
            }

            $this->ensureLead($trip);
        });
    }

    public function update(Traveller $traveller, array $details, bool $lead): void
    {
        DB::transaction(function () use ($traveller, $details, $lead) {
            $traveller->update($details);

            if ($lead && ! $traveller->is_lead) {
                $traveller->trip->travellers()->update(['is_lead' => false]);
                $traveller->forceFill(['is_lead' => true])->save();
            }
        });
    }

    public function remove(Traveller $traveller): void
    {
        DB::transaction(function () use ($traveller) {
            $traveller->delete();
            $this->ensureLead($traveller->trip);
        });
    }

    /** People from this customer's other trips who are not on this one yet, most recent first. */
    public function known(Trip $trip): Collection
    {
        $key = fn (Traveller $traveller) => mb_strtolower(trim($traveller->name));
        $here = $trip->travellers->map($key);

        return Traveller::query()
            ->where('trip_id', '!=', $trip->id)
            ->whereHas('trip', fn ($query) => $query->where('customer_id', $trip->customer_id))
            ->latest('id')
            ->limit(200)
            ->get(['id', 'name'])
            ->unique($key)
            ->reject(fn (Traveller $traveller) => $here->contains($key($traveller)))
            ->take(self::SUGGESTIONS)
            ->values();
    }

    private function ensureLead(Trip $trip): void
    {
        if ($trip->travellers()->where('is_lead', true)->doesntExist()) {
            $trip->travellers()->first()?->forceFill(['is_lead' => true])->save();
        }
    }
}
