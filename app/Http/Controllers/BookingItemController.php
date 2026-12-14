<?php

namespace App\Http\Controllers;

use App\Enums\BookingItemStatus;
use App\Http\Requests\BookingItem\AskSupplierRequest;
use App\Http\Requests\BookingItem\StoreBookingItemRequest;
use App\Http\Requests\BookingItem\UpdateBookingItemRequest;
use App\Http\Requests\BookingItem\UpdateBookingItemStatusRequest;
use App\Models\Booking;
use App\Models\BookingItem;
use App\Models\Supplier;
use App\Models\SupplierAvailability;
use App\Services\SupplierAvailabilityService;
use App\Support\WhatsApp;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

class BookingItemController extends Controller
{
    public function __construct(private SupplierAvailabilityService $availability) {}

    public function store(StoreBookingItemRequest $request, Booking $booking): RedirectResponse
    {
        if ($booking->isOperationallyLocked()) {
            abort(422, 'This booking is '.$booking->status->label().' — services can no longer be added.');
        }

        $data = $request->validated();

        $notice = $this->noticeFor($request, $data, null);

        $item = $booking->items()->create($data);

        return $this->saved($request, $item, 'Service added.', $notice);
    }

    public function update(UpdateBookingItemRequest $request, BookingItem $bookingItem): RedirectResponse
    {
        if ($bookingItem->booking->isOperationallyLocked()) {
            abort(422, 'This booking is '.$bookingItem->booking->status->label().' — services can no longer be edited.');
        }

        if ($bookingItem->status === BookingItemStatus::Cancelled) {
            abort(422, 'This service is cancelled and can no longer be edited.');
        }

        $originalSupplierId = $bookingItem->supplier_id;
        $originalCost = $bookingItem->cost;

        $data = $request->validated();

        $notice = $this->noticeFor($request, $data, $bookingItem);

        $bookingItem->update($data);

        if ($request->integer('supplier_id') !== $originalSupplierId) {
            activity()->performedOn($bookingItem->booking)->causedBy($request->user())
                ->log("Supplier changed on \"{$bookingItem->description}\".");
        }

        if ((float) $bookingItem->cost !== (float) $originalCost) {
            activity()->performedOn($bookingItem->booking)->causedBy($request->user())
                ->log("Cost on \"{$bookingItem->description}\" changed from ".number_format((float) $originalCost, 2).' to '.number_format((float) $bookingItem->cost, 2).'.');
        }

        return $this->saved($request, $bookingItem->refresh(), 'Service updated.', $notice);
    }

    /**
     * The "not available" note for the chosen supplier and dates, if there is
     * one the user should hear about. It never stops a save: staff may have
     * just been told a room is free. The booking keeps a record that it was
     * taken against the note.
     */
    private function noticeFor(Request $request, array &$data, ?BookingItem $item): ?SupplierAvailability
    {
        $supplier = empty($data['supplier_id']) ? null : Supplier::find($data['supplier_id']);
        $start = empty($data['start_at']) ? null : Carbon::parse($data['start_at']);
        $end = empty($data['end_at']) ? $start : Carbon::parse($data['end_at']);

        if ($supplier && $start && $this->availability->alreadyHeldBy($item, $supplier->id, $start, $end)) {
            return null;
        }

        $notice = $supplier && $start
            ? $this->availability->onDates(collect([$supplier]), $start, $end)[$supplier->id]['notice']
            : null;

        $data['conflict_overridden_by'] = $notice ? $request->user()->id : null;
        $data['conflict_overridden_at'] = $notice ? now() : null;
        $data['conflict_override_reason'] = $notice ? Str::limit('Marked not available: '.$notice->summary(), 250) : null;

        return $notice;
    }

    /** Success message, plus the reminder when the supplier had said no. */
    private function saved(Request $request, BookingItem $item, string $message, ?SupplierAvailability $notice): RedirectResponse
    {
        $response = redirect()->route('bookings.show', $item->booking)->with('status', $message);

        if ($notice) {
            activity()->performedOn($item->booking)->causedBy($request->user())
                ->log("\"{$item->description}\" saved with {$item->supplier->name}, who is marked not available for {$notice->summary()}.");

            $response->with('warning', "{$item->supplier->name} is marked not available for {$notice->summary()}. The service is saved; check with them that you have it.");
        }

        return $response;
    }

    /** Opens WhatsApp with the question typed in. A pending service becomes requested. */
    public function askSupplier(AskSupplierRequest $request, BookingItem $bookingItem): RedirectResponse
    {
        if ($bookingItem->booking->isOperationallyLocked()) {
            abort(422, 'This booking is '.$bookingItem->booking->status->label().' — suppliers can no longer be asked.');
        }

        if ($bookingItem->status === BookingItemStatus::Cancelled || ! $bookingItem->supplier) {
            abort(422, 'Choose a supplier for this service first.');
        }

        if ($bookingItem->status === BookingItemStatus::Pending) {
            $bookingItem->update(['status' => BookingItemStatus::Requested]);
        }

        activity()->performedOn($bookingItem->booking)->causedBy($request->user())
            ->log("{$bookingItem->supplier->name} messaged on WhatsApp about \"{$bookingItem->description}\".");

        return redirect()->away(WhatsApp::link($request->validated('supplier_phone'), $request->validated('supplier_message')));
    }

    public function updateStatus(UpdateBookingItemStatusRequest $request, BookingItem $bookingItem): RedirectResponse
    {
        if ($bookingItem->booking->isOperationallyLocked()) {
            abort(422, 'This booking is '.$bookingItem->booking->status->label().' — service status can no longer be changed.');
        }

        if ($bookingItem->status === BookingItemStatus::Cancelled) {
            abort(422, 'This service is already cancelled and its status can no longer be changed.');
        }

        $status = BookingItemStatus::from($request->string('status')->value());

        $attributes = ['status' => $status];

        if ($status === BookingItemStatus::Confirmed) {
            $supplier = $bookingItem->supplier;
            $attributes['supplier_name_snapshot'] = $supplier?->name;
            $attributes['supplier_phone_snapshot'] = $supplier?->phone;
        }

        if ($status === BookingItemStatus::Cancelled) {
            $attributes['cancelled_at'] = now();
            $attributes['cancellation_reason'] = $request->string('cancellation_reason')->value() ?: null;
        }

        $bookingItem->update($attributes);

        activity()->performedOn($bookingItem->booking)->causedBy($request->user())
            ->log("\"{$bookingItem->description}\" status changed to {$status->label()}.");

        return redirect()
            ->route('bookings.show', $bookingItem->booking)
            ->with('status', "Marked {$status->label()}.");
    }
}
