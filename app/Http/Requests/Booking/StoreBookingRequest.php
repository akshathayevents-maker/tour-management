<?php

namespace App\Http\Requests\Booking;

use App\Http\Requests\Concerns\AcceptsNewCustomer;
use App\Models\Booking;
use App\Models\Customer;
use App\Models\Trip;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * A booking either confirms an existing trip, or creates the trip (and, if
 * needed, the customer) in the same step.
 */
class StoreBookingRequest extends FormRequest
{
    use AcceptsNewCustomer;

    public function authorize(): bool
    {
        return $this->user()->can('create', Booking::class);
    }

    public function wantsNewTrip(): bool
    {
        return $this->input('trip_mode') === 'new';
    }

    public function rules(): array
    {
        if ($this->wantsNewTrip()) {
            return [
                ...$this->customerRules(),
                'destination' => ['required', 'string', 'max:255'],
                'start_date' => ['nullable', 'date'],
                'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
                'travellers_count' => ['nullable', 'integer', 'min:1', 'max:200'],
            ];
        }

        return [
            'customer_id' => [
                'required',
                Rule::exists(Customer::class, 'id')->where('company_id', $this->user()->company_id),
            ],
            'trip_id' => [
                'required',
                Rule::exists(Trip::class, 'id')->where('company_id', $this->user()->company_id),
            ],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            if ($this->wantsNewTrip() || $validator->errors()->isNotEmpty()) {
                return;
            }

            // The booking takes its customer from the trip, so a different
            // customer here would otherwise be dropped without a word.
            if (! Trip::whereKey($this->integer('trip_id'))->where('customer_id', $this->integer('customer_id'))->exists()) {
                $validator->errors()->add('trip_id', 'That trip belongs to a different customer.');
            }
        }];
    }
}
