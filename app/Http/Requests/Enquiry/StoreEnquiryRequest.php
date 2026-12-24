<?php

namespace App\Http\Requests\Enquiry;

use App\Http\Requests\Concerns\AcceptsNewCustomer;
use App\Http\Requests\Concerns\CollectsReferral;
use App\Http\Requests\Concerns\CollectsTravelWishes;
use App\Http\Requests\Concerns\SchedulesFirstFollowUp;
use App\Models\Enquiry;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class StoreEnquiryRequest extends FormRequest
{
    use AcceptsNewCustomer {
        messages as customerMessages;
    }
    use CollectsReferral, CollectsTravelWishes, SchedulesFirstFollowUp;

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
            'budget' => ['nullable', 'numeric', 'min:0'],
            ...$this->wishRules(),
            'notes' => ['nullable', 'string', 'max:5000'],
            ...$this->followUpRules(),
            ...$this->referralRules(),
        ];
    }

    public function messages(): array
    {
        return [...$this->customerMessages(), ...$this->wishMessages(), ...$this->referralMessages()];
    }

    public function after(): array
    {
        return [fn (Validator $validator) => $this->checkReferrer(
            $validator,
            $this->filled('new_customer_name') ? null : ($this->integer('customer_id') ?: null),
        )];
    }
}
