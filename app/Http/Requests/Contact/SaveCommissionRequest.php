<?php

namespace App\Http\Requests\Contact;

use App\Enums\CommissionStatus;
use App\Enums\PaymentMethod;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;

/** Recording, or changing, the commission for one referral. */
class SaveCommissionRequest extends FormRequest
{
    public function authorize(): bool
    {
        $commission = $this->route('referralCommission');

        return $commission
            ? $this->user()->can('update', $commission->contact)
            : $this->user()->can('update', $this->route('enquiry'));
    }

    public function rules(): array
    {
        return [
            'amount' => ['required', 'numeric', 'min:0.01', 'max:99999999'],
            'status' => ['required', new Enum(CommissionStatus::class)],
            'paid_on' => ['nullable', 'date', 'before_or_equal:today', Rule::requiredIf($this->input('status') === CommissionStatus::Paid->value)],
            'paid_method' => ['nullable', new Enum(PaymentMethod::class)],
            'note' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function messages(): array
    {
        return ['paid_on.required' => 'Say when it was paid.'];
    }

    public function fields(): array
    {
        $fields = $this->validated();
        if ($fields['status'] !== CommissionStatus::Paid->value) {
            $fields['paid_on'] = null;
            $fields['paid_method'] = null;
        }

        return $fields;
    }
}
