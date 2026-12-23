<?php

namespace App\Http\Requests\Company;

use App\Http\Requests\Concerns\CollectsBillingDetails;
use App\Models\TripDocument;
use App\Rules\Gstin;
use App\Support\Gst;
use App\Support\Upi;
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
            'upi_id' => ['nullable', 'string', 'max:100', 'regex:'.Upi::PATTERN],
            'document_retention_days' => ['nullable', 'integer', Rule::in(TripDocument::RETENTION_CHOICES)],
        ];
    }

    public function messages(): array
    {
        return [
            'sac_code.regex' => 'A SAC code is 4 to 8 digits, like 998555.',
            'upi_id.regex' => 'A UPI ID looks like yourname@okhdfcbank: no spaces, one @.',
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->prepareBillingDetails();

        if (is_string($upi = $this->input('upi_id'))) {
            $this->merge(['upi_id' => trim($upi) === '' ? null : trim($upi)]);
        }
    }

    protected function getRedirectUrl(): string
    {
        return route('company-settings.edit');
    }
}
