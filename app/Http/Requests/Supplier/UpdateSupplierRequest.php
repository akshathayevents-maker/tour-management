<?php

namespace App\Http\Requests\Supplier;

use App\Enums\SupplierType;
use App\Rules\NotAlreadyASupplier;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateSupplierRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('supplier'));
    }

    /** Only hotels have a hotel type. */
    protected function prepareForValidation(): void
    {
        if ($this->input('type') !== 'hotel') {
            $this->merge(['hotel_category' => null]);
        }
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255', new NotAlreadyASupplier($this->input('type'), $this->input('operating_location'), $this->route('supplier')?->id)],
            'type' => ['nullable', Rule::enum(SupplierType::class)],
            'hotel_category' => ['nullable', 'string', 'max:100'],
            'operating_location' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30'],
            'whatsapp' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:255'],
            'payment_terms' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'is_active' => ['nullable', 'boolean'],
        ];
    }
}
