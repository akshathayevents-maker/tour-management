<?php

namespace App\Http\Requests\SupplierAvailability;

use App\Models\Supplier;
use Illuminate\Foundation\Http\FormRequest;

class StoreSupplierAvailabilityRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('supplier'));
    }

    public function rules(): array
    {
        return [
            'starts_on' => ['required', 'date'],
            // Left empty for a single day.
            'ends_on' => ['nullable', 'date', 'after_or_equal:starts_on'],
            'reason' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function messages(): array
    {
        return [
            'starts_on.required' => 'Pick the date they are not available.',
            'ends_on.after_or_equal' => 'The last day cannot be before the first day.',
        ];
    }
}
