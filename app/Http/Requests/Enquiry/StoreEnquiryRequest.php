<?php

namespace App\Http\Requests\Enquiry;

use App\Http\Requests\Concerns\AcceptsNewCustomer;
use App\Http\Requests\Concerns\SchedulesFirstFollowUp;
use App\Models\Enquiry;
use Illuminate\Foundation\Http\FormRequest;

class StoreEnquiryRequest extends FormRequest
{
    use AcceptsNewCustomer, SchedulesFirstFollowUp;

    public function authorize(): bool
    {
        return $this->user()->can('create', Enquiry::class);
    }

    public function rules(): array
    {
        return [
            ...$this->customerRules(),
            'destination' => ['required', 'string', 'max:255'],
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'adults' => ['nullable', 'integer', 'min:0', 'max:50'],
            'children' => ['nullable', 'integer', 'min:0', 'max:50'],
            'budget' => ['nullable', 'numeric', 'min:0'],
            'hotel_category' => ['nullable', 'string', 'max:100'],
            'transport_required' => ['nullable', 'boolean'],
            'meal_plan' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:5000'],
            ...$this->followUpRules(),
        ];
    }
}
