<?php

namespace App\Http\Requests\Company;

use App\Support\WhatsApp;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

/** What a company's own admin may change. The name and access stay with the super admin. */
class UpdateCompanySettingsRequest extends FormRequest
{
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
        ];
    }

    protected function getRedirectUrl(): string
    {
        return route('company-settings.edit');
    }
}
