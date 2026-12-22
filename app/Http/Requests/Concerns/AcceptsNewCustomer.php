<?php

namespace App\Http\Requests\Concerns;

use App\Models\Customer;
use App\Rules\Gstin;
use App\Support\Gst;
use Illuminate\Validation\Rule;

/**
 * Lets a form name an existing customer or a brand-new one (name + phone),
 * so nobody has to leave a half-filled form to add a customer first.
 */
trait AcceptsNewCustomer
{
    /** Inputs that belong to the new customer, never to the record the form creates. */
    public const NEW_CUSTOMER_FIELDS = ['new_customer_name', 'new_customer_phone', 'new_customer_billing_name', 'new_customer_gstin'];

    protected function prepareForValidation(): void
    {
        // A chosen customer always wins over leftover "new customer" text.
        if ($this->filled('customer_id')) {
            $this->merge(array_fill_keys(self::NEW_CUSTOMER_FIELDS, null));
        } elseif (is_string($this->input('new_customer_gstin'))) {
            $this->merge(['new_customer_gstin' => Gst::normalize($this->input('new_customer_gstin'))]);
        }
    }

    protected function customerRules(): array
    {
        return [
            // Scoped to the user's own company's customers — never trust a
            // raw customer_id into another tenant's record.
            'customer_id' => [
                'nullable',
                'required_without_all:new_customer_name,new_customer_phone',
                Rule::exists(Customer::class, 'id')->where('company_id', $this->user()->company_id),
            ],
            'new_customer_name' => ['nullable', 'required_with:new_customer_phone', 'string', 'max:255'],
            'new_customer_phone' => ['nullable', 'required_with:new_customer_name', 'string', 'max:30'],
            // Optional: only business customers who want a GST bill.
            'new_customer_billing_name' => ['nullable', 'string', 'max:255'],
            'new_customer_gstin' => ['nullable', 'string', 'max:20', new Gstin],
        ];
    }

    public function messages(): array
    {
        return [
            'customer_id.required_without_all' => 'Choose a customer, or add a new one.',
            'new_customer_name.required_with' => 'Enter the new customer\'s name.',
            'new_customer_phone.required_with' => 'Enter the new customer\'s phone number.',
        ];
    }

    /** The chosen customer's id, creating the new customer when one was entered. Call inside a transaction. */
    public function resolveCustomerId(): int
    {
        if ($this->filled('customer_id')) {
            return $this->integer('customer_id');
        }

        $gstin = $this->validated('new_customer_gstin');

        $customer = Customer::create([
            'name' => $this->validated('new_customer_name'),
            'phone' => $this->validated('new_customer_phone'),
            'billing_name' => $this->validated('new_customer_billing_name'),
            'gstin' => $gstin,
            'state_code' => Gst::stateOf($gstin),
        ]);

        activity()->performedOn($customer)->causedBy($this->user())
            ->log("Customer \"{$customer->name}\" created.");

        return $customer->id;
    }
}
