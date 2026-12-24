<?php

namespace App\Http\Requests\Lead;

use App\Enums\LeadSource;
use App\Http\Requests\Concerns\CollectsReferral;
use App\Http\Requests\Concerns\SchedulesFirstFollowUp;
use App\Models\Lead;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;
use Illuminate\Validation\Validator;

class StoreLeadRequest extends FormRequest
{
    use CollectsReferral, SchedulesFirstFollowUp;

    public function authorize(): bool
    {
        return $this->user()->can('create', Lead::class);
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['required', 'string', 'max:30'],
            'source' => ['required', new Enum(LeadSource::class)],
            'destination' => ['nullable', 'string', 'max:255'],
            'travel_month' => ['nullable', 'date'],
            'travellers_count' => ['nullable', 'integer', 'min:1', 'max:100'],
            'budget' => ['nullable', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'owner_id' => ['nullable', Rule::exists(User::class, 'id')->where('company_id', $this->user()->company_id)->where('is_active', true)],
            ...$this->followUpRules(),
            ...$this->referralRules(withSource: false),
        ];
    }

    public function messages(): array
    {
        return $this->referralMessages();
    }

    public function after(): array
    {
        return [fn (Validator $validator) => $this->checkReferrer($validator, null)];
    }

    /** The lead's own columns, with the referral's. Call inside the save's transaction. */
    public function leadFields(): array
    {
        return [
            ...$this->safe()->except(['follow_up_on', ...self::REFERRAL_INPUTS, 'referral_type', 'referral_notes', 'campaign']),
            'referred_by_contact_id' => $this->referrerContact()?->id,
            'campaign' => $this->string('campaign')->squish()->value() ?: null,
        ];
    }
}
