<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\Customer;
use App\Models\Enquiry;
use App\Models\Lead;
use App\Models\Supplier;
use App\Models\Trip;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * One search over everything staff look up: by name, phone, place, or the
 * number of a booking or trip. Rows are capped per kind, totals are not.
 * The models keep every query inside the user's own company.
 */
class SearchService
{
    /** Enough to search with: two characters, or any booking or trip number. */
    public function isEnough(string $search): bool
    {
        return mb_strlen($search) >= 2 || ctype_digit($search);
    }

    /**
     * @return array{groups: Collection<string, array{label: string, total: int, rows: Collection}>, total: int}
     */
    public function find(string $search, int $perKind): array
    {
        if (! $this->isEnough($search)) {
            return ['groups' => collect(), 'total' => 0];
        }

        // "12", "#12", "booking 12" and "Trip #12" all mean a record number.
        $number = preg_match('/^(booking|trip)?\s*#?\s*(\d{1,9})$/i', $search, $found) ? (int) $found[2] : null;
        $only = strtolower($found[1] ?? '');
        $words = $this->words($search);

        $kinds = [
            'customer' => ['Customers', fn () => $this->people(Customer::query(), $words, ['phone', 'whatsapp'], ['name', 'email']), $this->customerRow(...)],
            'booking' => ['Bookings', fn () => $this->bookings($words, $number, $only !== ''), $this->bookingRow(...)],
            'trip' => ['Trips', fn () => $this->journeys(Trip::query(), $words, $number, $only !== '')->with('customer'), $this->tripRow(...)],
            'enquiry' => ['Enquiries', fn () => $this->journeys(Enquiry::query(), $words)->with('customer'), $this->enquiryRow(...)],
            // A converted lead is already found as a customer.
            'lead' => ['Leads', fn () => $this->people(Lead::query()->whereNull('converted_at'), $words, ['phone'], ['name', 'destination']), $this->leadRow(...)],
            'supplier' => ['Suppliers', fn () => $this->people(Supplier::query(), $words, ['phone', 'whatsapp'], ['name', 'email', 'operating_location']), $this->supplierRow(...)],
        ];

        if ($only !== '') {
            $kinds = [$only => $kinds[$only]];
        } elseif ($number !== null && strlen($found[2]) <= 6) {
            // Short numbers are more often a booking or trip than part of a phone number.
            $kinds = ['booking' => $kinds['booking'], 'trip' => $kinds['trip']] + $kinds;
        }

        $groups = collect($kinds)->map(function (array $kind) use ($perKind) {
            [$label, $query, $row] = $kind;
            $total = $query()->count();

            return [
                'label' => $label,
                'total' => $total,
                'rows' => $total ? $query()->latest('id')->limit($perKind)->get()->toBase()->map($row) : collect(),
            ];
        })->filter(fn (array $group) => $group['total'] > 0);

        return ['groups' => $groups, 'total' => $groups->sum('total')];
    }

    /** A phone number stays whole however it is spaced; anything else is matched word by word. */
    private function words(string $search): array
    {
        return preg_match('/^[\d\s()+#.-]+$/', $search)
            ? [trim($search, '# ')]
            : array_slice(preg_split('/\s+/', $search, -1, PREG_SPLIT_NO_EMPTY), 0, 6);
    }

    private function people(Builder $query, array $words, array $phones, array $texts): Builder
    {
        foreach ($words as $word) {
            $query->where(fn (Builder $query) => $this->matchAny($query, $word, $phones, $texts));
        }

        return $query->orderByRaw('case when lower(name) like ? then 0 else 1 end', [mb_strtolower(implode(' ', $words)).'%']);
    }

    /** Trips and enquiries: every word is in the destination or belongs to the customer. */
    private function journeys(Builder $query, array $words, ?int $number = null, bool $numberOnly = false): Builder
    {
        return $this->byNumberOr($query, $number, $numberOnly, function (Builder $query) use ($words) {
            foreach ($words as $word) {
                $query->where(fn (Builder $query) => $query
                    ->whereLike('destination', "%{$word}%")
                    ->orWhereHas('customer', fn (Builder $customer) => $this->matchCustomer($customer, $word)));
            }
        });
    }

    private function bookings(array $words, ?int $number, bool $numberOnly): Builder
    {
        return $this->byNumberOr(Booking::query(), $number, $numberOnly, function (Builder $query) use ($words) {
            foreach ($words as $word) {
                $query->where(fn (Builder $query) => $query
                    ->whereHas('trip', fn (Builder $trip) => $trip->whereLike('destination', "%{$word}%"))
                    ->orWhereHas('customer', fn (Builder $customer) => $this->matchCustomer($customer, $word))
                    ->orWhereHas('invoices', fn (Builder $invoice) => $invoice->whereLike('invoice_number', "%{$word}%"))
                    // What a hotel or driver quotes when they call back.
                    ->orWhereHas('items', fn (Builder $item) => $item->whereLike('confirmation_number', "%{$word}%")));
            }
        })->with(['customer', 'trip']);
    }

    /** The record with exactly this number comes first. */
    private function byNumberOr(Builder $query, ?int $number, bool $numberOnly, callable $match): Builder
    {
        if ($number === null) {
            return $query->where($match);
        }

        $key = $query->getModel()->getQualifiedKeyName();

        return $query
            ->where(fn (Builder $query) => $query->where($key, $number)->when(! $numberOnly, fn (Builder $query) => $query->orWhere($match)))
            ->orderByRaw("case when {$key} = ? then 0 else 1 end", [$number]);
    }

    private function matchCustomer(Builder $customer, string $word): void
    {
        $customer->where(fn (Builder $query) => $this->matchAny($query, $word, ['phone', 'whatsapp'], ['name']));
    }

    private function matchAny(Builder $query, string $word, array $phones, array $texts): void
    {
        foreach ($texts as $column) {
            $query->orWhereLike($column, "%{$word}%");
        }

        // Saved and typed numbers may differ in spaces, a leading 0 or the country code.
        $digits = preg_replace('/\D/', '', $word);
        if (strlen($digits) >= 3 && ! preg_match('/\pL/u', $word)) {
            foreach ($phones as $column) {
                $query->orWhereRaw(FormSuggestionService::digitsOf($column).' LIKE ?', ['%'.substr($digits, -10).'%']);
            }
        }
    }

    private function row(Model $record, string $title, array $meta, ?string $status = null, ?string $color = null): array
    {
        return [
            'title' => $title,
            'meta' => collect($meta)->filter()->join(' · '),
            'status' => $status,
            'color' => $color,
            'url' => route(Str::plural(Str::lower(class_basename($record))).'.show', $record),
        ];
    }

    private function customerRow(Customer $customer): array
    {
        return $this->row($customer, $customer->name, [$customer->phone, $customer->city]);
    }

    private function bookingRow(Booking $booking): array
    {
        return $this->row($booking, "Booking #{$booking->id}".($booking->trip ? ", {$booking->trip->destination}" : ''),
            [$booking->customer?->name, $this->dates($booking->trip?->start_date, $booking->trip?->end_date)], $booking->status->label(), $booking->status->badgeColor());
    }

    private function tripRow(Trip $trip): array
    {
        return $this->row($trip, $trip->destination,
            [$trip->customer?->name, $this->dates($trip->start_date, $trip->end_date) ?? 'No dates yet', "Trip #{$trip->id}"], $trip->status->label(), $trip->status->badgeColor());
    }

    private function enquiryRow(Enquiry $enquiry): array
    {
        return $this->row($enquiry, $enquiry->destination,
            [$enquiry->customer?->name, $this->dates($enquiry->start_date, $enquiry->end_date)], $enquiry->status->label(), $enquiry->status->badgeColor());
    }

    private function leadRow(Lead $lead): array
    {
        return $this->row($lead, $lead->name, [$lead->phone, $lead->destination], $lead->status->label(), $lead->status->badgeColor());
    }

    private function supplierRow(Supplier $supplier): array
    {
        return $this->row($supplier, $supplier->name, [$supplier->type?->label(), $supplier->operating_location, $supplier->phone],
            $supplier->is_active ? null : 'Not active', 'slate');
    }

    private function dates(?Carbon $start, ?Carbon $end): ?string
    {
        return match (true) {
            ! $start => null,
            ! $end || $end->isSameDay($start) => $start->format('j M Y'),
            default => $start->format('j M').' to '.$end->format('j M Y'),
        };
    }
}
