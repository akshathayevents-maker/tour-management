<?php

namespace App\Http\Requests\Invoice;

use App\Http\Requests\Concerns\CollectsBillingDetails;
use Illuminate\Foundation\Http\FormRequest;

class StoreInvoiceRequest extends FormRequest
{
    use CollectsBillingDetails;

    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('booking'));
    }

    public function rules(): array
    {
        return [
            // All optional — most small operators never need these filled in.
            'tax_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            ...$this->billingRules(),
            'save_to_customer' => ['nullable', 'boolean'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->prepareBillingDetails();
    }

    /** What to print under "Billed to", or null when the form did not send any, so the customer's saved details are used. */
    public function billing(): ?array
    {
        $fields = ['billing_name', 'gstin', 'state_code', 'billing_address'];

        if (! $this->hasAny($fields)) {
            return null;
        }

        return array_map(fn ($value) => filled($value) ? $value : null, $this->safe()->only($fields) + array_fill_keys($fields, null));
    }

    protected function getRedirectUrl(): string
    {
        return route('trips.show', [$this->route('booking')->trip, 'booking' => $this->route('booking')]).'#invoices';
    }
}
