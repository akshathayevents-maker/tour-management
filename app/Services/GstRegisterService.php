<?php

namespace App\Services;

use App\Enums\InvoiceStatus;
use App\Models\CreditNote;
use App\Models\Invoice;
use App\Support\Gst;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * One month of invoices and credit notes, the way an accountant files
 * GSTR-1: invoices add, credit notes take away. A plain (non-GST) invoice
 * that was cancelled has no credit note, so it is listed but not counted.
 */
class GstRegisterService
{
    public const COLUMNS = [
        'Date', 'Type', 'Number', 'Against invoice', 'Customer', 'Customer GSTIN', 'Place of supply', 'SAC',
        'Taxable value', 'Tax rate %', 'CGST', 'SGST', 'IGST', 'Total', 'Status',
    ];

    public function invoices(CarbonImmutable $month): Builder
    {
        return Invoice::query()->whereBetween('issued_at', [$month->startOfMonth()->toDateString(), $month->endOfMonth()->toDateString()]);
    }

    public function creditNotes(CarbonImmutable $month): Builder
    {
        return CreditNote::query()->whereBetween('issued_at', [$month->startOfMonth()->toDateString(), $month->endOfMonth()->toDateString()]);
    }

    /** Invoices that count: still active, or reversed by a credit note that is counted separately. */
    private function counted(Builder $invoices): Builder
    {
        return $invoices->where(fn (Builder $q) => $q->where('status', '!=', InvoiceStatus::Cancelled->value)->orWhereHas('creditNote'));
    }

    /** @return array{taxable: float, cgst: float, sgst: float, igst: float, tax: float, total: float, invoices: int, notes: int, uncounted: int} */
    public function totals(CarbonImmutable $month): array
    {
        $sum = fn (Builder $q) => $q->toBase()->selectRaw(
            'coalesce(sum(subtotal), 0) as taxable, coalesce(sum(cgst_amount), 0) as cgst, coalesce(sum(sgst_amount), 0) as sgst,'
            .' coalesce(sum(igst_amount), 0) as igst, coalesce(sum(tax_amount), 0) as tax, coalesce(sum(total), 0) as total'
        )->first();

        $in = $sum($this->counted($this->invoices($month)));
        $out = $sum($this->creditNotes($month));
        $net = fn (string $key) => round((float) $in->{$key} - (float) $out->{$key}, 2);

        return [
            'taxable' => $net('taxable'), 'cgst' => $net('cgst'), 'sgst' => $net('sgst'),
            'igst' => $net('igst'), 'tax' => $net('tax'), 'total' => $net('total'),
            'invoices' => $this->invoices($month)->count(),
            'notes' => $this->creditNotes($month)->count(),
            'uncounted' => $this->invoices($month)->where('status', InvoiceStatus::Cancelled->value)->whereDoesntHave('creditNote')->count(),
        ];
    }

    /** Rows in date order, at most $limit of them (null for all). */
    public function rows(CarbonImmutable $month, ?int $limit = null): Collection
    {
        $invoices = $this->invoices($month)->with('creditNote:id,invoice_id')->orderBy('issued_at')->orderBy('id')
            ->when($limit, fn ($q) => $q->limit($limit))->get()
            ->map(fn (Invoice $invoice) => $this->row($invoice, $invoice, 1, match (true) {
                ! $invoice->isCancelled() => 'Issued',
                $invoice->creditNote !== null => 'Cancelled (see credit note)',
                default => 'Cancelled (not counted)',
            }));

        $notes = $this->creditNotes($month)->with('invoice')->orderBy('issued_at')->orderBy('id')
            ->when($limit, fn ($q) => $q->limit($limit))->get()
            ->map(fn (CreditNote $note) => $this->row($note, $note->invoice, -1, 'Credit note'));

        return $invoices->concat($notes)->sortBy([['date', 'asc'], ['type', 'desc']])->values()
            ->when($limit, fn (Collection $rows) => $rows->take($limit));
    }

    private function row(Invoice|CreditNote $record, Invoice $invoice, int $sign, string $status): array
    {
        $money = fn ($value) => $value === null ? null : round($sign * (float) $value, 2);
        $isNote = $record instanceof CreditNote;

        return [
            'date' => $record->issued_at->toDateString(),
            'type' => $isNote ? 'Credit note' : 'Invoice',
            'number' => $isNote ? $record->credit_note_number : $record->invoice_number,
            'against' => $isNote ? $invoice->invoice_number : null,
            'customer' => $invoice->customer_name_snapshot,
            'gstin' => $invoice->customer_gstin,
            'place' => Gst::stateLabel($invoice->place_of_supply),
            'sac' => $invoice->sac_code,
            'taxable' => $money($record->subtotal),
            'rate' => $record->tax_rate === null ? null : (float) $record->tax_rate,
            'cgst' => $money($record->cgst_amount),
            'sgst' => $money($record->sgst_amount),
            'igst' => $money($record->igst_amount),
            'tax' => $money($record->tax_amount),
            'total' => $money($record->total),
            'status' => $status,
            'url' => route('invoices.show', $invoice),
            'counted' => $status !== 'Cancelled (not counted)',
        ];
    }
}
