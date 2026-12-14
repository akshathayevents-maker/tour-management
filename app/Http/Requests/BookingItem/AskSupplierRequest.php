<?php

namespace App\Http\Requests\BookingItem;

use App\Support\WhatsApp;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The number and message for a supplier. Field names differ from the customer
 * share form on the same page, so a failed send can never put a supplier's
 * message into the one meant for the customer.
 */
class AskSupplierRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('bookingItem')->booking);
    }

    public function rules(): array
    {
        return [
            'supplier_phone' => ['required', 'string', 'max:30', function (string $attribute, mixed $value, Closure $fail) {
                if (! WhatsApp::number($value)) {
                    $fail('That does not look like a full phone number.');
                }
            }],
            'supplier_message' => ['required', 'string', 'max:1500'],
        ];
    }

    protected function getRedirectUrl(): string
    {
        return route('bookings.show', $this->route('bookingItem')->booking_id);
    }
}
