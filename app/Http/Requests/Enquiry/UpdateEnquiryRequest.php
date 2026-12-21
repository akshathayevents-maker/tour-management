<?php

namespace App\Http\Requests\Enquiry;

use App\Enums\EnquiryStatus;
use App\Http\Requests\Concerns\CollectsTravelWishes;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Enum;

class UpdateEnquiryRequest extends FormRequest
{
    use CollectsTravelWishes;

    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('enquiry'));
    }

    public function rules(): array
    {
        return [
            'destination' => ['required', 'string', 'max:255'],
            'status' => ['required', new Enum(EnquiryStatus::class)],
            'lost_reason' => ['nullable', 'string', 'max:2000', 'required_if:status,'.EnquiryStatus::Lost->value],
            'travel_month' => ['nullable', 'date'],
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'budget' => ['nullable', 'numeric', 'min:0'],
            ...$this->wishRules(),
            'notes' => ['nullable', 'string', 'max:5000'],
        ];
    }

    public function messages(): array
    {
        return [...$this->wishMessages(), 'lost_reason.required_if' => 'Say why this enquiry was lost.'];
    }
}
