<?php

namespace App\Enums;

use Illuminate\Support\Carbon;

/** The rides a customer can ask for. An enquiry can need several. */
enum TransportNeed: string
{
    case AirportPickup = 'airport_pickup';
    case AirportDrop = 'airport_drop';
    case StationPickup = 'station_pickup';
    case StationDrop = 'station_drop';
    case Sightseeing = 'sightseeing';
    case WholeTrip = 'whole_trip';

    /**
     * The days this ride is needed on a trip. Sightseeing is agreed later.
     *
     * @return array{0: ?Carbon, 1: ?Carbon}
     */
    public function datesOn(?Carbon $start, ?Carbon $end): array
    {
        return match ($this) {
            self::AirportPickup, self::StationPickup => [$start, $start],
            self::AirportDrop, self::StationDrop => [$end, $end],
            self::WholeTrip => [$start, $start ? ($end ?? $start) : null],
            self::Sightseeing => [null, null],
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::AirportPickup => 'Airport pickup',
            self::AirportDrop => 'Airport drop',
            self::StationPickup => 'Railway station pickup',
            self::StationDrop => 'Railway station drop',
            self::Sightseeing => 'Sightseeing cab',
            self::WholeTrip => 'Cab for the whole trip',
        };
    }
}
