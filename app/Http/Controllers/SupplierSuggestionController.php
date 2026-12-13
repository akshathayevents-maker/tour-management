<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\Supplier;
use App\Services\SupplierAvailabilityService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * Suppliers for the service form on a booking, grouped by what we know about
 * them on the chosen dates. Every supplier can be picked: "unavailable" is
 * something to know before calling, not a lock.
 */
class SupplierSuggestionController extends Controller
{
    public function __construct(private SupplierAvailabilityService $availability) {}

    public function __invoke(Request $request, Booking $booking): JsonResponse
    {
        $this->authorize('view', $booking);

        $validated = $request->validate([
            'start_at' => ['required', 'date'],
            'end_at' => ['nullable', 'date', 'after_or_equal:start_at'],
            'category' => ['nullable', 'string'],
            'exclude_item_id' => ['nullable', 'integer'],
        ]);

        $start = Carbon::parse($validated['start_at']);
        $end = Carbon::parse($validated['end_at'] ?? $validated['start_at']);
        $destination = $booking->trip->destination;
        $item = isset($validated['exclude_item_id']) ? $booking->items()->find($validated['exclude_item_id']) : null;

        $suppliers = Supplier::where('is_active', true)
            ->when($request->filled('category'), fn ($q) => $q->where('type', $request->string('category')))
            ->orderBy('name')
            ->get();

        $known = $this->availability->onDates($suppliers, $start, $end, $item?->id);

        $groups = ['open' => [], 'booked' => [], 'unavailable' => []];

        foreach ($suppliers->sortByDesc(fn (Supplier $s) => $s->matchesDestination($destination)) as $supplier) {
            ['status' => $status, 'bookings' => $bookings, 'notice' => $notice] = $known[$supplier->id];

            if ($notice && $this->availability->alreadyHeldBy($item, $supplier->id, $start, $end)) {
                [$status, $notice] = [$bookings > 0 ? 'booked' : 'open', null];
            }

            $groups[$status][] = [
                'id' => $supplier->id,
                'name' => $supplier->name,
                'location' => $supplier->operating_location,
                'matches_destination' => $supplier->matchesDestination($destination),
                'bookings' => $bookings,
                'notice' => $notice ? ['summary' => $notice->summary(), 'noted' => $notice->notedLabel()] : null,
                'url' => route('suppliers.show', $supplier),
                'mark_url' => route('supplier-availabilities.store', $supplier),
            ];
        }

        return response()->json([
            'start_at' => $start->toDateString(),
            'end_at' => $end->toDateString(),
            'groups' => $groups,
        ]);
    }
}
