<?php

namespace App\Http\Controllers;

use App\Enums\BookingItemStatus;
use App\Enums\BookingStatus;
use App\Enums\SupplierAvailabilityType;
use App\Models\Booking;
use App\Models\BookingItem;
use App\Models\Supplier;
use App\Models\SupplierAvailability;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\View\View;

/**
 * Everything happening on one date, grouped by supplier: that answers "who do
 * we already have there, and can they take one more?". The calendar's filters
 * are not applied; they are only carried along for the way back.
 */
class SupplierCalendarDayController extends Controller
{
    public function __invoke(Request $request, string $date): View
    {
        $this->authorize('viewAny', Supplier::class);

        [$year, $month, $dayOfMonth] = array_map('intval', explode('-', $date));
        abort_unless($year > 0 && checkdate($month, $dayOfMonth, $year), 404);
        $day = Carbon::create($year, $month, $dayOfMonth);

        $items = BookingItem::query()->onDates($day, $day)
            ->with(['supplier', 'booking.customer', 'booking.trip'])
            ->orderBy('start_at')->orderBy('id')
            ->get();

        $notes = SupplierAvailability::query()
            ->overlapping($day->toDateString(), $day->toDateString())
            ->whereHas('supplier')
            ->with(['supplier', 'createdBy'])
            ->orderBy('starts_on')
            ->get()
            ->groupBy(fn (SupplierAvailability $note) => $note->type->value);
        $refusals = $notes->get(SupplierAvailabilityType::Unavailable->value, collect())->unique('supplier_id')->keyBy('supplier_id');

        // Sold-out suppliers first, services without a supplier last.
        $groups = $items->groupBy(fn (BookingItem $item) => $item->supplier_id ?? 0)
            ->map(fn (Collection $services, int $supplierId) => [
                'supplier' => $services->first()->supplier,
                'name' => $supplierId === 0 ? 'No supplier chosen yet'
                    : ($services->first()->supplier?->name ?? $services->first()->supplier_name_snapshot ?? 'Removed supplier'),
                'chosen' => $supplierId !== 0,
                'refusal' => $refusals->get($supplierId),
                'items' => $services,
                'bookings' => $services->unique('booking_id')->count(),
                'travellers' => $this->travellers($services->pluck('booking')),
                'unconfirmed' => $services->where('status', '!=', BookingItemStatus::Confirmed)->unique('booking_id')->count(),
            ])
            ->sortBy(fn (array $group) => [$group['chosen'] ? 0 : 1, $group['refusal'] ? 0 : 1, mb_strtolower($group['name'])])
            ->values();

        $moves = Booking::query()
            ->where('status', '!=', BookingStatus::Cancelled)
            ->whereHas('trip', fn ($trip) => $trip->where(fn ($q) => $q->whereDate('start_date', $day)->orWhereDate('end_date', $day)))
            ->with(['customer', 'trip'])
            ->orderBy('id')
            ->get();

        // Nothing can be fixed on a day that has passed or a trip that is done.
        $attention = $day->lt(today()) ? collect() : $items->filter(fn (BookingItem $item) => $item->booking->status !== BookingStatus::Completed
            && ($item->supplier_id === null || ($refusals->has($item->supplier_id) && $item->status !== BookingItemStatus::Confirmed)))->values();

        $bookings = $items->pluck('booking')->concat($moves);

        return view('supplier_calendar.day', [
            'day' => $day,
            'groups' => $groups,
            'serviceCount' => $items->count(),
            'attention' => $attention,
            'refusals' => $refusals,
            'moves' => $moves,
            'otherRefusals' => $refusals->except($items->pluck('supplier_id')->filter()->unique()->all())->values(),
            'free' => $notes->get(SupplierAvailabilityType::Available->value, collect())->unique('supplier_id')->values(),
            'bookingCount' => $bookings->unique('id')->count(),
            'travellerCount' => $this->travellers($bookings),
            'keep' => self::kept($request),
        ]);
    }

    /** The calendar's own query, so "back" returns to the same filtered view. */
    public static function kept(Request $request): array
    {
        return array_filter($request->only(['q', 'supplier_id', 'category', 'booking_status', 'show'])
            + ['view' => in_array($request->input('view'), ['week', 'agenda'], true) ? $request->input('view') : null]);
    }

    /** People, counted once per trip however many services they use. */
    private function travellers(Collection $bookings): int
    {
        return (int) $bookings->unique('trip_id')->sum(fn (Booking $booking) => $booking->trip->travellers_count ?? 0);
    }
}
