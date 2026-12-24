<?php

namespace App\Http\Requests\Lead;

use App\Enums\LeadSource;
use App\Enums\LeadStatus;
use App\Http\Requests\Concerns\CollectsReferral;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Enum;
use Illuminate\Validation\Validator;

class UpdateLeadRequest extends FormRequest
{
    use CollectsReferral;

    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('lead'));
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['required', 'string', 'max:30'],
            'source' => ['required', new Enum(LeadSource::class)],
            'status' => ['required', new Enum(LeadStatus::class)],
            'lost_reason' => ['nullable', 'string', 'max:2000', 'required_if:status,'.LeadStatus::Lost->value],
            'destination' => ['nullable', 'string', 'max:255'],
            'travel_month' => ['nullable', 'date'],
            'travellers_count' => ['nullable', 'integer', 'min:1', 'max:100'],
            'budget' => ['nullable', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'referral_shown' => ['nullable', 'boolean'],
            ...$this->referralRules(withSource: false),
        ];
    }

    public function messages(): array
    {
        return $this->referralMessages();
    }

    public function after(): array
    {
        return [fn (Validator $validator) => $this->boolean('referral_shown')
            ? $this->checkReferrer($validator, $this->route('lead')->customer_id, $this->route('lead')->referred_by_contact_id)
            : null];
    }

    /** Call inside the save's transaction. */
    public function leadFields(): array
    {
        $fields = $this->safe()->except(['referral_shown', ...self::REFERRAL_INPUTS, 'referral_type', 'referral_notes', 'campaign']);

        return $this->boolean('referral_shown') ? [
            ...$fields,
            'referred_by_contact_id' => $this->referrerContact()?->id,
            'campaign' => $this->string('campaign')->squish()->value() ?: null,
        ] : $fields;
    }
}
