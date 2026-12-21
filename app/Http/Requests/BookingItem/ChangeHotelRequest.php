<?php

namespace App\Http\Requests\BookingItem;

use App\Enums\SupplierType;
use App\Models\Supplier;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ChangeHotelRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('bookingItem')->booking);
    }

    public function rules(): array
    {
        return [
            'supplier_id' => [
                'required', 'integer',
                Rule::notIn([$this->route('bookingItem')->supplier_id]),
                Rule::exists(Supplier::class, 'id')
                    ->where('company_id', $this->user()->company_id)
                    ->where('type', SupplierType::Hotel->value)
                    ->where('is_active', true)
                    ->whereNull('deleted_at'),
            ],
            'cost' => ['nullable', 'numeric', 'min:0'],
            'old_not_available' => ['nullable', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'supplier_id.required' => 'Choose the new hotel.',
            'supplier_id.not_in' => 'That hotel is already on this service. Choose another one.',
            'supplier_id.exists' => 'Choose a hotel from your list.',
        ];
    }

    protected function getRedirectUrl(): string
    {
        return route('bookings.show', $this->route('bookingItem')->booking);
    }
}
