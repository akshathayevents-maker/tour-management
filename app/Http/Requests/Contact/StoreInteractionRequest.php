<?php

namespace App\Http\Requests\Contact;

use App\Enums\InteractionKind;
use App\Models\Enquiry;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;

class StoreInteractionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('contact'));
    }

    public function rules(): array
    {
        return [
            'kind' => ['required', new Enum(InteractionKind::class)],
            'happened_at' => ['nullable', 'date', 'before_or_equal:'.now()->addMinutes(5)->toDateTimeString(), 'after:'.now()->subYears(5)->toDateString()],
            'summary' => ['required', 'string', 'max:2000'],
            // Only one of their own referrals can be named here.
            'enquiry_id' => ['nullable', 'integer', Rule::exists(Enquiry::class, 'id')
                ->where('company_id', $this->user()->company_id)
                ->where('referred_by_contact_id', $this->route('contact')->id)],
            'follow_up_on' => ['nullable', 'date', 'after_or_equal:today'],
            'follow_up_reason' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function messages(): array
    {
        return [
            'summary.required' => 'Write a line about what was said.',
            'happened_at.before_or_equal' => 'This cannot be in the future. Use a follow-up for later.',
        ];
    }
}
