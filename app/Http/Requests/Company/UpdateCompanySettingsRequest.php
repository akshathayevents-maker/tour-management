<?php

namespace App\Http\Requests\Company;

use App\Http\Requests\Concerns\CollectsBillingDetails;
use App\Rules\Gstin;
use App\Support\Gst;
use App\Support\WhatsApp;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** What a company's own admin may change. The name and access stay with the super admin. */
class UpdateCompanySettingsRequest extends FormRequest
{
    use CollectsBillingDetails;

    public function authorize(): bool
    {
        return $this->user()->can('updateSettings', $this->user()->company);
    }

    public function rules(): array
    {
        return [
            'phone' => ['nullable', 'string', 'max:30', function (string $attribute, mixed $value, Closure $fail) {
                // Customers' WhatsApp buttons are made from it.
                if (! WhatsApp::number($value)) {
                    $fail('That does not look like a full phone number.');
                }
            }],
            'email' => ['nullable', 'email', 'max:255'],
            'address' => ['nullable', 'string', 'max:500'],
            'quotation_terms' => ['nullable', 'string', 'max:5000'],
            'gstin' => ['nullable', 'string', 'max:20', new Gstin],
            'state_code' => ['nullable', 'string', Rule::in(array_keys(Gst::STATES))],
            'default_tax_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'sac_code' => ['nullable', 'string', 'regex:/^[0-9]{4,8}$/'],
        ];
    }

    public function messages(): array
    {
        return ['sac_code.regex' => 'A SAC code is 4 to 8 digits, like 998555.'];
    }

    protected function prepareForValidation(): void
    {
        $this->prepareBillingDetails();
    }

    protected function getRedirectUrl(): string
    {
        return route('company-settings.edit');
    }
}
