<?php

namespace App\Http\Requests\BookingItem;

use App\Enums\BookingItemStatus;
use App\Enums\PaymentMethod;
use App\Models\BookingItem;
use App\Models\Supplier;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * The short form on each service: everything is optional, so staff fill in
 * what they know now and come back for the rest.
 */
class QuickFillBookingItemRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('bookingItem')->booking);
    }

    public function rules(): array
    {
        return [
            'supplier_id' => ['nullable', Rule::exists(Supplier::class, 'id')->where('company_id', $this->user()->company_id)],
            'sell_price' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            'cost' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            'status' => ['nullable', Rule::enum(BookingItemStatus::class)->except([BookingItemStatus::Cancelled])],
            'confirmation_number' => ['nullable', 'string', 'max:100'],
            'supplier_paid' => ['nullable', 'numeric', 'min:0.01', 'max:99999999'],
            'customer_paid' => ['nullable', 'numeric', 'min:0.01', 'max:99999999'],
            'paid_method' => ['nullable', Rule::enum(PaymentMethod::class)],
        ];
    }

    public function messages(): array
    {
        return [
            'supplier_paid.min' => 'Leave it empty if nothing was paid.',
            'customer_paid.min' => 'Leave it empty if nothing was paid.',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            /** @var BookingItem $item */
            $item = $this->route('bookingItem');

            if ($this->filled('supplier_paid') && ! $this->filled('supplier_id') && ! $item->supplier_id) {
                $validator->errors()->add('supplier_paid', 'Choose who you paid first.');
            }

            if (! $this->filled('customer_paid')) {
                return;
            }

            if (! $this->filled('paid_method')) {
                $validator->errors()->add('paid_method', 'How did the customer pay?');
            }

            // The new price counts: typing the price and the advance together is the usual case.
            $booking = $item->booking;
            $remaining = $booking->amountRemaining() + ((float) $this->input('sell_price', $item->sell_price) - (float) $item->sell_price) * (1 + $booking->taxRate() / 100);

            if ((float) $this->input('customer_paid') > round($remaining, 2)) {
                $validator->errors()->add('customer_paid', $remaining > 0
                    ? 'More than the customer still owes ('.number_format($remaining, 2).').'
                    : 'Set the customer price first, or this would be more than they owe.');
            }
        });
    }

    /** Errors open the same service again, with what was typed. */
    protected function getRedirectUrl(): string
    {
        return route('bookings.show', $this->route('bookingItem')->booking).'#item-'.$this->route('bookingItem')->id.'-quick';
    }
}
