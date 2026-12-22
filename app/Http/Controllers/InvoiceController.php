<?php

namespace App\Http\Controllers;

use App\Enums\InvoiceStatus;
use App\Http\Requests\Invoice\CancelInvoiceRequest;
use App\Http\Requests\Invoice\StoreInvoiceRequest;
use App\Models\Booking;
use App\Models\Invoice;
use App\Services\InvoiceService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;
use InvalidArgumentException;

class InvoiceController extends Controller
{
    public function store(StoreInvoiceRequest $request, Booking $booking, InvoiceService $invoices): RedirectResponse
    {
        try {
            $taxRate = $request->filled('tax_rate') ? (float) $request->input('tax_rate') : null;
            $billing = $request->billing();
            $invoice = $invoices->createForBooking($booking, $taxRate, $billing);
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['invoice' => $e->getMessage()]);
        }

        activity()->performedOn($booking)->causedBy($request->user())
            ->log("Invoice {$invoice->invoice_number} issued.");

        // The next invoice for this customer starts from the same details.
        if ($billing !== null && $request->boolean('save_to_customer')) {
            $customer = $booking->customer->fill($billing);

            if ($customer->isDirty()) {
                $customer->save();
                activity()->performedOn($customer)->causedBy($request->user())
                    ->log('Billing details saved from invoice '.$invoice->invoice_number.'.');
            }
        }

        return redirect()
            ->route('invoices.show', $invoice)
            ->with('status', "Invoice {$invoice->invoice_number} created.");
    }

    public function show(Invoice $invoice): View
    {
        $this->authorize('view', $invoice->booking);

        $invoice->load('lineItems', 'creator', 'booking.customer', 'booking.trip', 'booking.company', 'booking.items', 'booking.payments', 'booking.refunds', 'booking.invoices');

        return view('invoices.show', compact('invoice'));
    }

    /**
     * Print-friendly customer-facing invoice — same authorization as
     * show(), chrome-free view. Cancelled invoices remain printable
     * (matching show(), which has no lifecycle gate either); the status
     * and cancellation reason are simply rendered so the printed copy
     * isn't misleading.
     */
    public function print(Invoice $invoice): View
    {
        $this->authorize('view', $invoice->booking);

        $invoice->load('lineItems', 'booking.trip', 'booking.company', 'booking.customer');

        return view('invoices.print', compact('invoice'));
    }

    public function cancel(CancelInvoiceRequest $request, Invoice $invoice): RedirectResponse
    {
        if ($invoice->isCancelled()) {
            abort(422, 'This invoice is already cancelled.');
        }

        $invoice->update([
            'status' => InvoiceStatus::Cancelled,
            'cancelled_at' => now(),
            'cancellation_reason' => $request->string('cancellation_reason')->value() ?: null,
        ]);

        activity()->performedOn($invoice->booking)->causedBy($request->user())
            ->log("Invoice {$invoice->invoice_number} cancelled.");

        return redirect()
            ->route('invoices.show', $invoice)
            ->with('status', 'Invoice cancelled.');
    }
}
