<?php

namespace App\Http\Controllers;

use App\Enums\BookingItemStatus;
use App\Enums\BookingStatus;
use App\Enums\QuotationLineCategory;
use App\Enums\SupplierAvailabilityType;
use App\Enums\SupplierType;
use App\Models\BookingItem;
use App\Models\Supplier;
use App\Models\SupplierAvailability;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\View\View;

class SupplierCalendarController extends Controller
{
    private const PENDING_STATUSES = [
        BookingItemStatus::Pending, BookingItemStatus::Requested, BookingItemStatus::Held,
    ];

    public function __invoke(Request $request): View|RedirectResponse
    {
        $this->authorize('viewAny', Supplier::class);

        $view = $request->string('view')->value() ?: 'month';
        $view = in_array($view, ['month', 'week', 'day', 'agenda'], true) ? $view : 'month';

        $anchor = $request->filled('date') ? Carbon::parse($request->string('date')) : now();
        $keep = SupplierCalendarDayController::kept($request);

        // One day has its own page; older links to the day view still work.
        if ($view === 'day') {
            return redirect()->route('supplier-calendar.day', ['date' => $anchor->toDateString(), ...$keep]);
        }

        [$rangeStart, $rangeEnd, $gridStart, $gridEnd] = match ($view) {
            'week' => [
                $anchor->copy()->startOfWeek(), $anchor->copy()->endOfWeek(),
                $anchor->copy()->startOfWeek(), $anchor->copy()->endOfWeek(),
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

        $search = is_string($request->input('q')) ? trim($request->input('q')) : '';
        $supplierMatches = fn ($q) => $q->where(fn ($s) => $s->whereLike('name', "%{$search}%")->orWhereLike('operating_location', "%{$search}%"));

        $filters = fn ($q) => $q
            ->when($request->filled('supplier_id'), fn ($qq) => $qq->where('supplier_id', Supplier::idFromKey($request->input('supplier_id')) ?? 0))
            ->when($request->filled('category'), fn ($qq) => $qq->where('category', $request->input('category')))
            ->when($request->filled('booking_status'), fn ($qq) => $qq->whereHas('booking', fn ($b) => $b->where('status', $request->input('booking_status'))))
            ->when($search !== '', fn ($qq) => $qq->where(fn ($any) => $any
                ->whereHas('booking.customer', fn ($c) => $c->where(fn ($n) => $n->whereLike('name', "%{$search}%")->orWhereLike('phone', "%{$search}%")))
                ->orWhereHas('booking.trip', fn ($t) => $t->whereLike('destination', "%{$search}%"))
                ->orWhereHas('supplier', $supplierMatches)));

        // Booking items in the visible grid are always loaded (for the
        // KPI strip), regardless of which event-type toggles are on —
        // unchecking one only hides those cards, it shouldn't make the
        // period's own numbers lie.
        // Cancelled bookings only show when someone filters for them.
        $wantsCancelled = $request->input('booking_status') === BookingStatus::Cancelled->value;
        $itemsInGrid = $filters($wantsCancelled
            ? BookingItem::query()->betweenDates($gridStart, $gridEnd)
            : BookingItem::query()->onDates($gridStart, $gridEnd))
            ->with(['supplier', 'booking.customer', 'booking.trip'])
            ->get();

        // The same filters for supplier notes. A guide's work is sold as an
        // activity; food, packages and "other" can come from any supplier. A
        // search that finds a booking also finds its supplier's notes: whoever
        // looks up that trip must see that the hotel has sold out.
        $supplierTypes = match ($request->input('category')) {
            'hotel' => [SupplierType::Hotel],
            'transport' => [SupplierType::Transport],
            'activity' => [SupplierType::Activity, SupplierType::Guide],
            default => null,
        };
        $noteFilters = fn ($q) => $q
            ->when($request->filled('supplier_id'), fn ($qq) => $qq->where('supplier_id', Supplier::idFromKey($request->input('supplier_id')) ?? 0))
            ->when($supplierTypes, fn ($qq) => $qq->whereHas('supplier', fn ($s) => $s->whereIn('type', $supplierTypes)))
            ->when($search !== '', fn ($qq) => $qq->where(fn ($any) => $any
                ->whereHas('supplier', $supplierMatches)
                ->orWhereIn('supplier_id', $itemsInGrid->pluck('supplier_id')->filter()->unique())));

        $events = collect();

        $visibleItems = $itemsInGrid->filter(function ($item) use ($show) {
            $isPending = in_array($item->status, self::PENDING_STATUSES, true);

            return ($isPending && in_array('pending', $show, true))
                || (! $isPending && $item->status === BookingItemStatus::Confirmed && in_array('confirmed', $show, true));
        });

        $visibleItems->each(fn ($item) => $events->push($this->bookingEvent($item)));

        if (in_array('unavailable', $show, true) || in_array('available', $show, true)) {
            $types = array_values(array_filter([
                in_array('unavailable', $show, true) ? SupplierAvailabilityType::Unavailable->value : null,
                in_array('available', $show, true) ? SupplierAvailabilityType::Available->value : null,
            ]));

            $availabilities = SupplierAvailability::query()
                ->whereIn('type', $types)
                ->where('starts_on', '<=', $gridEnd->toDateString())
                ->where('ends_on', '>=', $gridStart->toDateString())
                ->tap($noteFilters)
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
                    'supplier_id' => $a->supplier_id,
                    'url' => route('suppliers.show', $a->supplier).'#not-available',
                ]);
            }
        }

        // Expand every event across each day it spans (clamped to the
        // visible grid) so a multi-day booking or a declared-unavailable
        // range actually renders on every day it covers, not just its
        // first day.
        //
        // Not-available notes come first: they matter most to whoever is
        // about to book, so busy days must not push them out of view.
        $held = $this->bookingsHeld($events->where('type', 'unavailable')->pluck('supplier_id')->unique(), $gridStart, $gridEnd);
        $eventsByDate = collect();
        foreach ($events->sortBy(fn ($event) => $event['type'] === 'unavailable' ? 0 : 1) as $event) {
            // max() can hand back $gridStart itself, so copy before moving it.
            $cursor = $event['start']->max($gridStart)->copy();
            $last = $event['end']->copy()->min($gridEnd);

            while ($cursor->lte($last)) {
                $key = $cursor->toDateString();
                $eventsByDate->put($key, $eventsByDate->get($key, collect())->push(
                    $event['type'] === 'unavailable' ? [...$event, 'held' => $held[$event['supplier_id']][$key] ?? null] : $event
                ));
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
        // period named above it + filters, never a derivative of the
        // show-filtered $events used for rendering cards. A month's grid also
        // shows days of the months around it; those do not count.
        $counted = $itemsInGrid->filter(fn ($i) => $i->booking->status !== BookingStatus::Cancelled
            && $i->start_at->lte($rangeEnd)
            && ($i->end_at ?? $i->start_at)->gte($rangeStart));
        $activeSupplierCount = Supplier::where('is_active', true)->count();
        $suppliersWithBooking = $counted->pluck('supplier_id')->filter()->unique()->count();
        $blockingCount = SupplierAvailability::query()
            ->notAvailable($rangeStart, $rangeEnd)
            ->tap($noteFilters)
            ->count();
        $upcomingCount = $counted->filter(fn ($i) => $i->start_at->isAfter(now()) || $i->start_at->isToday())->count();

        // Today's work and blockings are always surfaced, whichever month is
        // open and whatever the filters and show[] toggles say — an operator checking
        // "today" should never be told it is clear when it is not.
        $todaysItems = BookingItem::query()->onDates(today(), today())
            ->with(['supplier', 'booking.customer', 'booking.trip'])
            ->orderBy('start_at')
            ->get();

        $todaysBlockings = SupplierAvailability::query()
            ->where('type', SupplierAvailabilityType::Unavailable)
            ->where('starts_on', '<=', today()->toDateString())
            ->where('ends_on', '>=', today()->toDateString())
            ->with('supplier')
            ->get();

        $kpis = [
            // Bookings, not services: one booking can have several.
            'confirmed' => $counted->where('status', BookingItemStatus::Confirmed)->unique('booking_id')->count(),
            'pending' => $counted->filter(fn ($i) => in_array($i->status, self::PENDING_STATUSES, true))->count(),
            'upcoming' => $upcomingCount,
            'revenue' => $counted->sum('sell_price'),
            'utilization' => $activeSupplierCount > 0 ? round(($suppliersWithBooking / $activeSupplierCount) * 100) : 0,
            'blockings' => $blockingCount,
            'active_suppliers' => $activeSupplierCount,
            'today_count' => $todaysItems->unique('booking_id')->count(),
            'today_revenue' => $todaysItems->sum('sell_price'),
        ];

        return view('supplier_calendar.index', [
            'view' => $view,
            'anchor' => $anchor,
            'keep' => $keep,
            'rangeStart' => $rangeStart,
            'rangeEnd' => $rangeEnd,
            'days' => $days,
            'eventsByDate' => $eventsByDate,
            'events' => $events->sortBy(fn ($e) => $e['start']->toDateString())->values(),
            'resultCount' => $events->count(),
            'todaysEvents' => $todaysItems->map(fn ($item) => $this->bookingEvent($item)),
            'todaysBlockings' => $todaysBlockings,
            'suppliers' => $suppliers,
            'filtered' => $search !== '' || $request->anyFilled(['supplier_id', 'category', 'booking_status']),
            'categories' => QuotationLineCategory::cases(),
            'bookingStatuses' => BookingStatus::cases(),
            'show' => $show,
            'kpis' => $kpis,
        ]);
    }

    private function bookingEvent(BookingItem $item): array
    {
        $start = $item->start_at;
        $end = $item->end_at ?? $start;

        return [
            'id' => 'booking-'.$item->id,
            'type' => 'booking',
            'family' => in_array($item->status, self::PENDING_STATUSES, true) ? 'pending' : 'confirmed',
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
        ];
    }

    /**
     * Our own bookings with suppliers that are marked not available, per day.
     * "Sold out" only stops new bookings, so the calendar says what we already
     * have there. Ignores the page's filters: a customer filter must not make
     * the other bookings look gone.
     *
     * @param  Collection<int, int>  $supplierIds
     * @return array<int, array<string, array{total: int, unconfirmed: int}>> by supplier id, then date
     */
    private function bookingsHeld(Collection $supplierIds, Carbon $from, Carbon $to): array
    {
        if ($supplierIds->isEmpty()) {
            return [];
        }

        $confirmed = [];
        $items = BookingItem::query()->onDates($from, $to)->whereIn('supplier_id', $supplierIds)
            ->get(['booking_id', 'supplier_id', 'start_at', 'end_at', 'status']);

        foreach ($items as $item) {
            $day = $item->start_at->copy()->startOfDay()->max($from)->copy();
            $last = ($item->end_at ?? $item->start_at)->copy()->min($to);

            for (; $day->lte($last); $day->addDay()) {
                $slot = &$confirmed[$item->supplier_id][$day->toDateString()][$item->booking_id];
                $slot = ($slot ?? true) && $item->status === BookingItemStatus::Confirmed;
                unset($slot);
            }
        }

        return array_map(fn ($days) => array_map(fn ($bookings) => [
            'total' => count($bookings),
            'unconfirmed' => count(array_filter($bookings, fn ($isConfirmed) => ! $isConfirmed)),
        ], $days), $confirmed);
    }
}
