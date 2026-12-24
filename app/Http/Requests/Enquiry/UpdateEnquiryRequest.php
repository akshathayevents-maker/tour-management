<?php

namespace App\Http\Requests\Enquiry;

use App\Enums\EnquiryStatus;
use App\Http\Requests\Concerns\CollectsReferral;
use App\Http\Requests\Concerns\CollectsTravelWishes;
use App\Models\Enquiry;
use App\Services\ReferrerService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Enum;
use Illuminate\Validation\Validator;

class UpdateEnquiryRequest extends FormRequest
{
    use CollectsReferral, CollectsTravelWishes;

    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('enquiry'));
    }

    public function rules(): array
    {
        return [
            'destination' => ['required', 'string', 'max:255'],
            'status' => ['required', new Enum(EnquiryStatus::class)],
            'lost_reason' => ['nullable', 'string', 'max:2000', 'required_if:status,'.EnquiryStatus::Lost->value],
            'travel_month' => ['nullable', 'date'],
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'budget' => ['nullable', 'numeric', 'min:0'],
            ...$this->wishRules(),
            'notes' => ['nullable', 'string', 'max:5000'],
            'referral_shown' => ['nullable', 'boolean'],
            ...$this->referralRules(),
        ];
    }

    public function messages(): array
    {
        return [...$this->wishMessages(), ...$this->referralMessages(), 'lost_reason.required_if' => 'Say why this enquiry was lost.'];
    }

    /** Only a form that showed the referral section may change it. */
    public function changesReferral(): bool
    {
        return $this->boolean('referral_shown');
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            /** @var Enquiry $enquiry */
            $enquiry = $this->route('enquiry');
            if (! $this->changesReferral()) {
                return;
            }

            $this->checkReferrer($validator, $enquiry->customer_id, $enquiry->referred_by_contact_id);

            // A commission is owed to one person: it has to go before the credit can move.
            $commission = $enquiry->commission;
            $choice = $this->string('referrer')->value();
            $staying = $choice !== '' && app(ReferrerService::class)->existing($choice)?->id === $commission?->contact_id;
            if ($commission && ! $staying && ! $validator->errors()->has('referrer')) {
                $validator->errors()->add('referrer', "A commission is recorded for {$commission->contact->name} on this enquiry. Remove it before changing who referred them.");
            }
        }];
    }
}
