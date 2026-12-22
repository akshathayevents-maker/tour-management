<?php

namespace App\Http\Controllers;

use App\Http\Requests\CustomerRefund\StoreCustomerRefundRequest;
use App\Http\Requests\CustomerRefund\VoidCustomerRefundRequest;
use App\Models\Booking;
use App\Models\CustomerRefund;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;

/** Money given back to a customer: after a cancellation, or when they paid too much. */
class CustomerRefundController extends Controller
{
    public function store(StoreCustomerRefundRequest $request, Booking $booking): RedirectResponse
    {
        $refund = DB::transaction(function () use ($request, $booking) {
            // Two quick clicks must not give the same money back twice.
            Booking::query()->lockForUpdate()->findOrFail($booking->id);

            if ((float) $request->validated('refund_amount') > $booking->fresh()->totalPaid()) {
                return null;
            }

            return $booking->refunds()->create($request->refund());
        });

        if (! $refund) {
            return back()->withErrors(['refund_amount' => 'That is more than they have paid now.'])->withFragment('give-back');
        }

        activity()->performedOn($booking)->causedBy($request->user())
            ->log('Refund of '.number_format($refund->amount, 2).' given back ('.$refund->method->label().').');

        return redirect()
            ->route('trips.show', [$booking->trip, 'booking' => $booking])
            ->withFragment('payments')
            ->with('status', 'Refund noted. What they paid is now '.number_format($booking->fresh()->totalPaid(), 2).'.');
    }

    public function void(VoidCustomerRefundRequest $request, CustomerRefund $customerRefund): RedirectResponse
    {
        if ($customerRefund->isVoided()) {
            abort(422, 'This refund has already been removed.');
        }

        $customerRefund->void($request->string('reason')->value());
        $booking = $customerRefund->booking;

        activity()->performedOn($booking)->causedBy($request->user())
            ->log('Refund of '.number_format($customerRefund->amount, 2).' removed.');

        return redirect()
            ->route('trips.show', [$booking->trip, 'booking' => $booking])
            ->withFragment('payments')
            ->with('status', 'Refund removed.');
    }
}
