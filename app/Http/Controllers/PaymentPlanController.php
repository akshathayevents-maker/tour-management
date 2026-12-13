<?php

namespace App\Http\Controllers;

use App\Http\Requests\PaymentPlan\UpdatePaymentPlanRequest;
use App\Models\Booking;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;

class PaymentPlanController extends Controller
{
    /** Replaces the whole plan: the form always shows and saves every row. */
    public function update(UpdatePaymentPlanRequest $request, Booking $booking): RedirectResponse
    {
        abort_if($booking->isOperationallyLocked(), 422, 'Only a confirmed booking can change its payment plan.');

        $rows = $request->validated('instalments') ?? [];

        DB::transaction(function () use ($booking, $rows) {
            $booking->instalments()->delete();
            // company_id comes from the booking, not from who is signed in.
            foreach ($rows as $row) {
                $booking->instalments()->make($row)->forceFill(['company_id' => $booking->company_id])->save();
            }
        });

        $summary = collect($rows)->sortBy('due_on')
            ->map(fn (array $row) => number_format((float) $row['amount'], 2).' by '.date('j M Y', strtotime($row['due_on'])))
            ->implode(', ');

        activity()->performedOn($booking)->causedBy($request->user())
            ->log($rows ? "Payment plan set: {$summary}." : 'Payment plan removed.');

        return redirect()->route('bookings.show', $booking)
            ->with('status', $rows ? 'Payment plan saved.' : 'Payment plan removed.');
    }
}
