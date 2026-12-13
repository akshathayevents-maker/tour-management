<?php

namespace App\Http\Requests\Traveller;

use App\Enums\IdDocumentType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateTravellerRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('traveller')->trip);
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'date_of_birth' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today', 'after:1900-01-01'],
            'phone' => ['nullable', 'string', 'max:30'],
            'nationality' => ['nullable', 'string', 'max:60'],
            'id_type' => ['nullable', 'required_with:id_number,id_expires_on', Rule::enum(IdDocumentType::class)],
            'id_number' => ['nullable', 'string', 'max:50'],
            'id_expires_on' => ['nullable', 'date_format:Y-m-d'],
            'notes' => ['nullable', 'string', 'max:500'],
            'is_lead' => ['nullable', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'id_type.required_with' => 'Choose which document this is.',
            'date_of_birth.before_or_equal' => 'Date of birth cannot be in the future.',
        ];
    }
}
