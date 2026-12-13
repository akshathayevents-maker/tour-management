<?php

namespace App\Http\Controllers;

use App\Enums\BookingItemStatus;
use App\Enums\BookingStatus;
use App\Enums\SupplierAvailabilityType;
use App\Models\BookingItem;
use App\Models\Customer;
use App\Models\Supplier;
use App\Models\SupplierAvailability;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

class SupplierCalendarController extends Controller
{
    private const PENDING_STATUSES = [
        BookingItemStatus::Pending, BookingItemStatus::Requested, BookingItemStatus::Held,
    ];

    public function __invoke(Request $request): View
    {
        $this->authorize('viewAny', Supplier::class);

        $view = $request->string('view')->value() ?: 'month';
        $view = in_array($view, ['month', 'week', 'day', 'agenda'], true) ? $view : 'month';

        $anchor = $request->filled('date') ? Carbon::parse($request->string('date')) : now();

        [$rangeStart, $rangeEnd, $gridStart, $gridEnd] = match ($view) {
            'week' => [
                $anchor->copy()->startOfWeek(), $anchor->copy()->endOfWeek(),
                $anchor->copy()->startOfWeek(), $anchor->copy()->endOfWeek(),
            ],
            'day' => [
                $anchor->copy()->startOfDay(), $anchor->copy()->endOfDay(),
                $anchor->copy()->startOfDay(), $anchor->copy()->endOfDay(),
            ],
            'agenda' => [
                $anchor->copy()->startOfDay(), $anchor->copy()->addDays(30)->endOfDay(),
                $anchor->copy()->startOfDay(), $anchor->copy()->addDays(30)->endOfDay(),
            ],
            default => [
                $anchor->copy()->startOfMonth(), $anchor->copy()->endOfMonth(),
                $anchor->copy()->startOfMonth()->startOfWeek(), $anchor->copy()->endOfMonth()->endOfWeek(),
            ],
        };

        // Event-visibility toggles — four distinguishable families instead
        // of the old single "bookings" bucket, so confirmed vs pending
        // allocations can be shown/hidden independently (same colour
        // mapping as the calendar cards and the KPI strip).
        $show = $request->has('show')
            ? array_intersect((array) $request->input('show'), ['confirmed', 'pending', 'unavailable', 'available'])
            : ['confirmed', 'pending', 'unavailable'];

        $suppliers = Supplier::query()->where('is_active', true)->orderBy('name')->get();
        $customers = Customer::query()->orderBy('name')->limit(200)->get();

        $filters = fn ($q) => $q
            ->when($request->filled('supplier_id'), fn ($qq) => $qq->where('supplier_id', $request->input('supplier_id')))
            ->when($request->filled('category'), fn ($qq) => $qq->where('category', $request->input('category')))
            ->when($request->filled('customer_id'), fn ($qq) => $qq->whereHas('booking', fn ($b) => $b->where('customer_id', $request->input('customer_id'))))
            ->when($request->filled('booking_status'), fn ($qq) => $qq->whereHas('booking', fn ($b) => $b->where('status', $request->input('booking_status'))))
            ->when($request->filled('destination'), fn ($qq) => $qq->whereHas('booking.trip', fn ($t) => $t->where('destination', 'like', '%'.$request->string('destination').'%')));

        // Booking items in the visible grid are always loaded (for the
        // KPI strip), regardless of which event-type toggles are on —
        // unchecking one only hides those cards, it shouldn't make the
        // period's own numbers lie.
        $itemsInGrid = $filters(BookingItem::query()
            ->whereIn('status', BookingItemStatus::activeForConflicts())
            ->whereNotNull('start_at')
            ->where('start_at', '<=', $gridEnd)
            ->where(fn ($q) => $q->where('end_at', '>=', $gridStart)->orWhereNull('end_at')))
            ->with(['supplier', 'booking.customer', 'booking.trip'])
            ->get();

        $events = collect();

        $visibleItems = $itemsInGrid->filter(function ($item) use ($show) {
            $isPending = in_array($item->status, self::PENDING_STATUSES, true);

            return ($isPending && in_array('pending', $show, true))
                || (! $isPending && $item->status === BookingItemStatus::Confirmed && in_array('confirmed', $show, true));
        });

        foreach ($visibleItems as $item) {
            $start = $item->start_at->copy();
            $end = $item->end_at ?? $item->start_at;
            $isPending = in_array($item->status, self::PENDING_STATUSES, true);

            $events->push([
                'id' => 'booking-'.$item->id,
                'type' => 'booking',
                'family' => $isPending ? 'pending' : 'confirmed',
                'start' => $start->copy()->startOfDay(),
                'end' => $end->copy()->startOfDay(),
                'title' => $item->booking->customer->name,
                'subtitle' => ($item->supplier?->name ?? $item->description).' · '.$item->booking->trip->destination,
                'time_label' => $start->format('d M').($end->isSameDay($start) ? '' : ' – '.$end->format('d M')),
                'amount' => (float) $item->sell_price,
                'status' => $item->status->value,
                'status_label' => $item->status->label(),
                'booking_status' => $item->booking->status->value,
                'booking_status_label' => $item->booking->status->label(),
                'url' => route('bookings.show', $item->booking),
            ]);
        }

        if (in_array('unavailable', $show, true) || in_array('available', $show, true)) {
            $types = array_values(array_filter([
                in_array('unavailable', $show, true) ? SupplierAvailabilityType::Unavailable->value : null,
                in_array('available', $show, true) ? SupplierAvailabilityType::Available->value : null,
            ]));

            $availabilities = SupplierAvailability::query()
                ->whereIn('type', $types)
                ->where('starts_on', '<=', $gridEnd->toDateString())
                ->where('ends_on', '>=', $gridStart->toDateString())
                ->when($request->filled('supplier_id'), fn ($q) => $q->where('supplier_id', $request->input('supplier_id')))
                ->with('supplier')
                ->get();

            foreach ($availabilities as $a) {
                $events->push([
                    'id' => 'availability-'.$a->id,
                    'type' => $a->type->value,
                    'family' => $a->type->value,
                    'start' => $a->starts_on->copy(),
                    'end' => $a->ends_on->copy(),
                    'title' => $a->supplier->name,
                    'subtitle' => $a->type === SupplierAvailabilityType::Unavailable ? ($a->reason ?? 'Not available') : 'Declared available',
                    'time_label' => $a->starts_on->format('d M').($a->ends_on->isSameDay($a->starts_on) ? '' : ' – '.$a->ends_on->format('d M')),
                    'amount' => null,
                    'status' => $a->type->value,
                    'status_label' => $a->type->label(),
                    'booking_status' => null,
                    'booking_status_label' => null,
                    'url' => route('suppliers.show', $a->supplier),
                ]);
            }
        }

        // Expand every event across each day it spans (clamped to the
        // visible grid) so a multi-day booking or a declared-unavailable
        // range actually renders on every day it covers, not just its
        // first day.
        $eventsByDate = collect();
        foreach ($events as $event) {
            $cursor = $event['start']->copy()->max($gridStart);
            $last = $event['end']->copy()->min($gridEnd);

            while ($cursor->lte($last)) {
                $key = $cursor->toDateString();
                $eventsByDate->put($key, $eventsByDate->get($key, collect())->push($event));
                $cursor->addDay();
            }
        }

        $days = collect();
        $cursor = $gridStart->copy();
        while ($cursor->lte($gridEnd)) {
            $days->push($cursor->copy());
            $cursor->addDay();
        }

        // KPI strip — always unbounded-accurate aggregates scoped to the
        // visible grid + filters, never a derivative of the show-filtered
        // $events used for rendering cards.
        $activeSupplierCount = Supplier::where('is_active', true)->count();
        $suppliersWithBookingInGrid = $itemsInGrid->pluck('supplier_id')->filter()->unique()->count();
        $blockingCountInGrid = SupplierAvailability::query()
            ->where('type', SupplierAvailabilityType::Unavailable)
            ->where('starts_on', '<=', $gridEnd->toDateString())
            ->where('ends_on', '>=', $gridStart->toDateString())
            ->when($request->filled('supplier_id'), fn ($q) => $q->where('supplier_id', $request->input('supplier_id')))
            ->count();
        $upcomingCount = $itemsInGrid->filter(fn ($i) => $i->start_at->isAfter(now()) || $i->start_at->isToday())->count();

        $todaysItems = $itemsInGrid->filter(fn ($i) => now()->between($i->start_at->copy()->startOfDay(), ($i->end_at ?? $i->start_at)->copy()->endOfDay()));

        // Today's blockings are always surfaced regardless of the show[]
        // toggles — an operator checking "today" should never have a
        // supplier unavailability hidden just because they turned off
        // that event family for the grid.
        $todaysBlockings = SupplierAvailability::query()
            ->where('type', SupplierAvailabilityType::Unavailable)
            ->where('starts_on', '<=', today()->toDateString())
            ->where('ends_on', '>=', today()->toDateString())
            ->when($request->filled('supplier_id'), fn ($q) => $q->where('supplier_id', $request->input('supplier_id')))
            ->with('supplier')
            ->get();

        $kpis = [
            'confirmed' => $itemsInGrid->filter(fn ($i) => $i->status === BookingItemStatus::Confirmed)->count(),
            'pending' => $itemsInGrid->filter(fn ($i) => in_array($i->status, self::PENDING_STATUSES, true))->count(),
            'upcoming' => $upcomingCount,
            'revenue' => $itemsInGrid->sum('sell_price'),
            'utilization' => $activeSupplierCount > 0 ? round(($suppliersWithBookingInGrid / $activeSupplierCount) * 100) : 0,
            'blockings' => $blockingCountInGrid,
            'active_suppliers' => $activeSupplierCount,
            'today_count' => $todaysItems->count(),
            'today_revenue' => $todaysItems->sum('sell_price'),
        ];

        return view('supplier_calendar.index', [
            'view' => $view,
            'anchor' => $anchor,
            'rangeStart' => $rangeStart,
            'rangeEnd' => $rangeEnd,
            'days' => $days,
            'eventsByDate' => $eventsByDate,
            'events' => $events->sortBy(fn ($e) => $e['start']->toDateString())->values(),
            'resultCount' => $events->count(),
            'todaysEvents' => $eventsByDate->get(now()->toDateString(), collect()),
            'todaysBlockings' => $todaysBlockings,
            'suppliers' => $suppliers,
            'customers' => $customers,
            'categories' => \App\Enums\QuotationLineCategory::cases(),
            'bookingStatuses' => BookingStatus::cases(),
            'show' => $show,
            'kpis' => $kpis,
        ]);
    }
}
