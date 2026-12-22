<?php

namespace App\Services;

use App\Enums\BookingItemStatus;
use App\Models\Booking;
use App\Models\BookingItem;
use Illuminate\Support\Str;

/**
 * What is still left to arrange on a booking, worked out from the booking
 * itself, in the order staff do it: who provides each service, its price,
 * the supplier's yes, then the customer's money. Each open step points at
 * the exact form that finishes it, so nobody has to hunt for where to type.
 *
 * Only what this booking has is listed: a hotel-only booking never asks
 * about cabs or a day plan.
 */
class BookingNextSteps
{
    /**
     * @return array{open: list<array>, done: list<array>, required: int, requiredDone: int}
     */
    public function for(Booking $booking): array
    {
        $steps = [];
        $active = $booking->items->where('status', '!=', BookingItemStatus::Cancelled);

        if ($active->isEmpty()) {
            $steps[] = $this->step('Add what you are booking', 'A hotel, a cab, an activity: add each one as a service. Only add what you arrange for this customer.', false, link: ['Add a service', '#add-service']);
        }

        foreach ($active as $item) {
            array_push($steps, ...$this->serviceSteps($item));
        }

        $steps[] = $this->payment($booking);
        $steps[] = $this->names($booking);
        $steps[] = $this->tripPage($booking);

        $steps = array_values(array_filter($steps));
        $open = array_values(array_filter($steps, fn (array $step) => ! $step['done']));
        $required = array_filter($steps, fn (array $step) => ! $step['optional']);

        // Things that must happen first, then the nice-to-haves.
        usort($open, fn (array $a, array $b) => $a['optional'] <=> $b['optional']);

        return [
            'open' => $open,
            'done' => array_values(array_filter($steps, fn (array $step) => $step['done'])),
            'required' => count($required),
            'requiredDone' => count(array_filter($required, fn (array $step) => $step['done'])),
        ];
    }

    private function serviceSteps(BookingItem $item): array
    {
        $what = '“'.Str::limit($item->description, 60).'”';
        $supplier = $item->supplier?->name ?? $item->supplier_name_snapshot;
        $kind = $item->category ? strtolower($item->category->label()) : 'supplier';

        $choose = $this->step(
            $supplier ? "{$supplier} provides {$what}" : "Choose the {$kind} for {$what}",
            'Pick who provides it from your suppliers. Skip this if you arrange it yourself.',
            $supplier !== null,
            link: ['Choose supplier', "#item-{$item->id}-quick", 'supplier_id'],
        );

        $price = $this->step(
            $item->sell_price !== null ? "Price set for {$what}: ".number_format((float) $item->sell_price, 2) : "Set the customer's price for {$what}",
            'Type what the customer pays and, if you know it, what the supplier charges you. The customer total and payments use this.',
            $item->sell_price !== null,
            link: ['Add price', "#item-{$item->id}-quick", 'sell_price'],
        );

        $confirmed = $item->status === BookingItemStatus::Confirmed;
        $confirm = $this->step(
            match (true) {
                $confirmed => ($supplier ? "{$supplier} confirmed " : 'Confirmed ').$what,
                $supplier !== null => "Get {$supplier} to confirm {$what}",
                default => "Confirm {$what}",
            },
            match ($item->status) {
                BookingItemStatus::Requested => 'You asked them already. When they say yes, mark it confirmed.',
                BookingItemStatus::Held => 'They are holding it for you. Mark it confirmed once it is final.',
                default => $supplier ? 'Ask them on WhatsApp. When they say yes, mark it confirmed.' : 'Mark it confirmed when it is arranged.',
            },
            $confirmed,
            link: $supplier && $item->status === BookingItemStatus::Pending && $item->supplier ? ['Ask on WhatsApp', "#item-{$item->id}-ask"] : null,
            confirm: $item,
        );

        return [$choose, $price, $confirm];
    }

    private function payment(Booking $booking): ?array
    {
        if (! $booking->isBillable()) {
            return null;
        }

        $priced = $booking->totalSellPrice() > 0;
        $due = $booking->amountRemaining();

        if ($due < 0) {
            return $this->step('Overpaid by '.number_format(abs($due), 2), 'The customer paid more than the services cost now. Refund the difference or add the missing service.', false, link: ['Give it back', '#give-back']);
        }

        return $this->step(
            match (true) {
                ! $priced => 'Collect payment from the customer',
                $due > 0 => 'Collect payment from the customer: '.number_format($due, 2).' due',
                default => 'Customer paid in full',
            },
            $priced ? 'Record each amount they pay, an advance or the full price.' : 'Once the prices are set, record what the customer pays here.',
            $priced && $due <= 0,
            link: $priced ? ['Record payment', '#record-payment', 'amount'] : null,
            waiting: ! $priced,
        );
    }

    private function names(Booking $booking): ?array
    {
        $trip = $booking->trip;
        $named = $trip->travellers->count();
        $expected = $trip->travellers_count;

        if ($expected && $named >= $expected) {
            return $this->step("All {$named} traveller names added", '', true);
        }

        if (! $expected && $named > 0) {
            return $this->step("{$named} traveller ".Str::plural('name', $named).' added', '', true);
        }

        return $this->step(
            $expected ? "Add traveller names ({$named} of {$expected})" : 'Add traveller names',
            'Hotels and drivers often ask for the guest list. Skip this if nobody needs it.',
            false,
            optional: true,
            link: ['Add names', '#travellers', 'names'],
        );
    }

    private function tripPage(Booking $booking): array
    {
        return $this->step(
            $booking->trip_token ? 'Trip page shared with the customer' : 'Send the customer their trip page',
            'One link with their services, vouchers and payments. It stays up to date by itself.',
            (bool) $booking->trip_token,
            optional: true,
            link: ['Send trip page', '#trip-page'],
        );
    }

    private function step(string $title, string $why, bool $done, bool $optional = false, ?array $link = null, ?BookingItem $confirm = null, bool $waiting = false): array
    {
        return compact('title', 'why', 'done', 'optional', 'link', 'confirm', 'waiting');
    }
}
