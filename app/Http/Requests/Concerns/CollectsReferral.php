<?php

namespace App\Http\Requests\Concerns;

use App\Enums\ContactCategory;
use App\Enums\LeadSource;
use App\Enums\ReferralType;
use App\Models\Contact;
use App\Models\Customer;
use App\Services\FormSuggestionService;
use App\Services\ReferrerService;
use Illuminate\Validation\Rules\Enum;
use Illuminate\Validation\Validator;

/**
 * "Who sent them" on the enquiry and lead forms: an existing contact, a
 * customer (whose linked contact is made the first time), or a new contact
 * typed in right there. Inactive contacts cannot be chosen again, but one
 * already on the record stays when the form is saved.
 */
trait CollectsReferral
{
    /** Inputs that are not columns: leave them out of the record's own fields. */
    public const REFERRAL_INPUTS = ['referrer', 'new_referrer_name', 'new_referrer_phone', 'new_referrer_category'];

    /** Lead and enquiry columns the referral fills. */
    public const REFERRAL_COLUMNS = ['referral_type', 'source', 'campaign', 'referral_notes'];

    protected function referralRules(bool $withSource = true): array
    {
        return [
            'referrer' => ['nullable', 'string', 'regex:/^(contact|customer):\d{1,18}$/'],
            'new_referrer_name' => ['nullable', 'string', 'max:255', 'required_with:new_referrer_phone'],
            'new_referrer_phone' => ['nullable', 'string', 'max:30'],
            'new_referrer_category' => ['nullable', new Enum(ContactCategory::class)],
            'referral_type' => ['nullable', new Enum(ReferralType::class)],
            ...($withSource ? ['source' => ['nullable', new Enum(LeadSource::class)]] : []),
            'campaign' => ['nullable', 'string', 'max:100'],
            'referral_notes' => ['nullable', 'string', 'max:2000'],
        ];
    }

    protected function referralMessages(): array
    {
        return [
            'referrer.regex' => 'Choose who referred them from the list.',
            'new_referrer_name.required_with' => 'Type the name of the person who referred them.',
        ];
    }

    /**
     * @param  int|null  $customerId  the customer the record is for, so nobody is credited with referring themselves
     * @param  int|null  $currentId  the referrer already saved on the record
     */
    protected function checkReferrer(Validator $validator, ?int $customerId, ?int $currentId = null): void
    {
        if ($validator->errors()->hasAny(['referrer', 'new_referrer_name', 'new_referrer_phone'])) {
            return;
        }

        $referrers = app(ReferrerService::class);
        $choice = $this->string('referrer')->value();

        if ($choice !== '') {
            [$kind] = ReferrerService::parse($choice);
            $contact = $referrers->existing($choice);
            $found = $kind === ReferrerService::CONTACT ? $contact !== null : ($contact !== null || Customer::query()->whereKey(ReferrerService::parse($choice)[1])->exists());

            if (! $found) {
                $validator->errors()->add('referrer', 'That contact was not found. Choose again from the list.');
            } elseif ($contact && ! $contact->is_active && $contact->id !== $currentId) {
                $validator->errors()->add('referrer', "{$contact->name} is marked inactive. Reactivate them in Contacts to record new referrals.");
            } elseif ($customerId && $referrers->customerIdOf($choice) === $customerId) {
                $validator->errors()->add('referrer', 'A customer cannot refer their own enquiry.');
            }

            return;
        }

        if ($this->filled('new_referrer_name')) {
            $match = $this->phoneMatch($this->string('new_referrer_phone')->value());
            if ($match instanceof Contact && ! $match->is_active && $match->id !== $currentId) {
                $validator->errors()->add('new_referrer_phone', "This number belongs to {$match->name}, who is marked inactive. Reactivate them in Contacts first.");
            } elseif ($customerId && ($match instanceof Contact ? $match->customer_id : $match) === $customerId) {
                $validator->errors()->add('new_referrer_phone', 'This is the customer\'s own number. A customer cannot refer their own enquiry.');
            }
        }
    }

    /** Contact with this phone, else the id of a customer with it. Creates nothing. */
    private function phoneMatch(string $phone): Contact|int|null
    {
        $digits = substr(preg_replace('/\D/', '', $phone), -10);
        if (strlen($digits) < 7) {
            return null;
        }

        return Contact::query()->whereRaw(FormSuggestionService::digitsOf('phone').' LIKE ?', ["%{$digits}"])->oldest('id')->first()
            ?? app(FormSuggestionService::class)->customersWithPhone($phone)->first()?->id;
    }

    /** True when the form says nothing about who referred them. */
    public function namesNoReferrer(): bool
    {
        return ! $this->filled('referrer') && ! $this->filled('new_referrer_name');
    }

    /**
     * The contact the form chose, made now if it is new or a customer's first
     * referral. Call inside the save's transaction.
     */
    public function referrerContact(): ?Contact
    {
        $referrers = app(ReferrerService::class);

        if ($this->filled('referrer')) {
            return $referrers->resolve($this->string('referrer')->value());
        }

        if ($this->filled('new_referrer_name')) {
            return $referrers->quickAdd(
                $this->string('new_referrer_name')->squish()->value(),
                $this->string('new_referrer_phone')->trim()->value() ?: null,
                ContactCategory::tryFrom($this->string('new_referrer_category')->value()) ?? ContactCategory::ReferralPartner,
            );
        }

        return null;
    }

    /** Enquiry columns for the referral. Type and source follow the contact unless staff chose them. */
    public function referralFields(?Contact $contact): array
    {
        $type = ReferralType::tryFrom($this->string('referral_type')->value());
        $source = LeadSource::tryFrom($this->string('source')->value());

        return [
            'referred_by_contact_id' => $contact?->id,
            'referral_type' => $contact ? ($type ?? $contact->category->referralType()) : null,
            'source' => $source ?? ($contact ? ($contact->category === ContactCategory::PastCustomer ? LeadSource::ExistingCustomer : LeadSource::Referral) : null),
            'campaign' => $this->string('campaign')->squish()->value() ?: null,
            'referral_notes' => $contact ? ($this->string('referral_notes')->trim()->value() ?: null) : null,
        ];
    }
}
