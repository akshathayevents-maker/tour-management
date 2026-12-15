<?php

namespace App\Http\Requests\Booking;

use App\Http\Requests\Concerns\CollectsTravelWishes;
use App\Models\Booking;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Arr;

/** Books an enquiry. Only the destination is needed; everything else can follow on the booking. */
class BookEnquiryRequest extends FormRequest
{
    use CollectsTravelWishes;

    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('enquiry')) && $this->user()->can('create', Booking::class);
    }

    public function rules(): array
    {
        return [
            'destination' => ['required', 'string', 'max:255'],
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'travellers_count' => ['nullable', 'integer', 'min:1', 'max:200'],
            ...Arr::only($this->wishRules(), ['rooms', 'meal_plan', 'hotel_ids', 'hotel_ids.*', 'transport_needs', 'transport_needs.*']),
        ];
    }

    public function messages(): array
    {
        return $this->wishMessages();
    }
}
