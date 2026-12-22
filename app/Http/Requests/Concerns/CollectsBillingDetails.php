<?php

namespace App\Http\Requests\Concerns;

use App\Rules\Gstin;
use App\Support\Gst;
use Illuminate\Validation\Rule;

/**
 * Optional billing and GST details. The GST number is cleaned up, and the
 * state is read from its first two digits when nobody picked one.
 */
trait CollectsBillingDetails
{
    protected function prepareBillingDetails(string $gstin = 'gstin', string $state = 'state_code'): void
    {
        if (! $this->has($gstin) || ! is_string($this->input($gstin))) {
            return;
        }

        $clean = Gst::normalize($this->input($gstin));
        $merge = [$gstin => $clean];

        if (blank($this->input($state)) && Gst::isValid($clean)) {
            $merge[$state] = Gst::stateOf($clean);
        }

        $this->merge($merge);
    }

    protected function billingRules(string $prefix = ''): array
    {
        return [
            $prefix.'billing_name' => ['nullable', 'string', 'max:255'],
            $prefix.'gstin' => ['nullable', 'string', 'max:20', new Gstin],
            $prefix.'state_code' => ['nullable', 'string', Rule::in(array_keys(Gst::STATES))],
            $prefix.'billing_address' => ['nullable', 'string', 'max:500'],
        ];
    }
}
