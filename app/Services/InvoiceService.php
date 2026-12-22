<?php

namespace App\Services;

use App\Enums\BookingItemStatus;
use App\Enums\InvoiceStatus;
use App\Models\Booking;
use App\Models\CreditNote;
use App\Models\Invoice;
use App\Support\CompanyCounter;
use App\Support\Gst;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Owns invoice creation: numbering and the BookingItem -> line-item
 * snapshot. An invoice is a record of what the booking looked like at
 * the moment it was issued — never recomputed from live BookingItems
 * afterwards, even if those items later change.
 */
class InvoiceService
{
    /** $billing is who to bill (billing_name, gstin, state_code, billing_address); null uses the customer's saved details. */
    public function createForBooking(Booking $booking, ?float $taxRate = null, ?array $billing = null): Invoice
    {
        $items = $booking->items()
            ->whereNotNull('sell_price')
            ->where('status', '!=', BookingItemStatus::Cancelled)
            ->get();

        if ($items->isEmpty()) {
            throw new InvalidArgumentException('This booking has no priced services to invoice.');
        }

        $customer = $booking->customer;
        $company = $booking->company;
        $billing ??= $customer->only(['billing_name', 'gstin', 'state_code', 'billing_address']);
        $gstin = filled($company->gstin) ? $company->gstin : null;
        // Where the service is billed to: the customer's state, else the company's own.
        $placeOfSupply = $gstin ? ($billing['state_code'] ?? Gst::stateOf($billing['gstin'] ?? null) ?? $company->state_code) : null;

        return DB::transaction(function () use ($booking, $items, $taxRate, $billing, $company, $gstin, $placeOfSupply, $customer) {
            $subtotal = (float) $items->sum('sell_price');
            $taxAmount = $taxRate !== null ? round($subtotal * $taxRate / 100, 2) : null;
            $total = $subtotal + ($taxAmount ?? 0);
            $split = Gst::split($taxAmount, $gstin, $company->state_code, $placeOfSupply);

            $invoice = $booking->invoices()->create([
                'invoice_number' => $this->nextInvoiceNumber($booking->company_id),
                'issued_at' => now()->toDateString(),
                'status' => InvoiceStatus::Issued,
                'subtotal' => $subtotal,
                'tax_rate' => $taxRate,
                'tax_amount' => $taxAmount,
                'total' => $total,
                'customer_name_snapshot' => $billing['billing_name'] ?? $customer->name,
                'billing_address_snapshot' => $billing['billing_address'] ?? null,
                'customer_gstin' => $billing['gstin'] ?? null,
                'company_gstin' => $gstin,
                'company_state_code' => $gstin ? $company->state_code : null,
                'place_of_supply' => $placeOfSupply,
                'sac_code' => $gstin ? ($company->sac_code ?: Gst::TOUR_OPERATOR_SAC) : null,
                'cgst_amount' => $split['cgst'],
                'sgst_amount' => $split['sgst'],
                'igst_amount' => $split['igst'],
            ]);

            foreach ($items as $index => $item) {
                $invoice->lineItems()->create([
                    'description' => $item->description,
                    'amount' => $item->sell_price,
                    'sort_order' => $index,
                ]);
            }

            return $invoice;
        });
    }

    /**
     * Cancels an invoice. A GST tax invoice is reversed by a credit note
     * for the full amount; a plain invoice is only marked cancelled.
     */
    public function cancel(Invoice $invoice, ?string $reason): ?CreditNote
    {
        return DB::transaction(function () use ($invoice, $reason) {
            $invoice->update([
                'status' => InvoiceStatus::Cancelled,
                'cancelled_at' => now(),
                'cancellation_reason' => $reason,
            ]);

            if (! $invoice->isGst() || $invoice->creditNote()->exists()) {
                return null;
            }

            return $invoice->creditNote()->create([
                'credit_note_number' => 'CN-'.str_pad((string) CompanyCounter::next($invoice->company_id, 'credit_notes'), 4, '0', STR_PAD_LEFT),
                'issued_at' => now()->toDateString(),
                'reason' => $reason,
                ...$invoice->only(['subtotal', 'tax_rate', 'tax_amount', 'cgst_amount', 'sgst_amount', 'igst_amount', 'total']),
            ]);
        });
    }

    private function nextInvoiceNumber(int $companyId): string
    {
        return 'INV-'.str_pad((string) CompanyCounter::next($companyId, 'invoices'), 4, '0', STR_PAD_LEFT);
    }
}
