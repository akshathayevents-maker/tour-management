<?php

namespace App\Http\Requests\Contact;

use App\Enums\ContactCategory;
use App\Models\Contact;
use App\Models\Customer;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;
use Illuminate\Validation\Validator;

/** The new and edit forms of a contact, and the quick add box. */
class SaveContactRequest extends FormRequest
{
    public function authorize(): bool
    {
        $contact = $this->route('contact');

        return $contact ? $this->user()->can('update', $contact) : $this->user()->can('create', Contact::class);
    }

    protected function prepareForValidation(): void
    {
        // Typed as "agent, goa, weddings": a list once saved.
        $tags = collect(is_string($this->input('tags')) ? explode(',', $this->input('tags')) : (array) $this->input('tags', []))
            ->filter(fn ($tag) => is_string($tag))
            ->map(fn (string $tag) => mb_strtolower(trim(preg_replace('/\s+/', ' ', $tag))))
            ->filter()->unique()->values()->all();

        // The "introduced by" picker sends "contact:12"; the column holds 12.
        $introducer = $this->input('introduced_by_contact_id');
        $introducer = is_string($introducer) && preg_match('/^contact:(\d{1,18})$/', $introducer, $match) ? $match[1] : $introducer;

        $this->merge(['tags' => $tags, 'introduced_by_contact_id' => $introducer ?: null]);
    }

    public function rules(): array
    {
        $company = $this->user()->company_id;

        return [
            'name' => ['required', 'string', 'max:255'],
            'organisation' => ['nullable', 'string', 'max:255'],
            'category' => ['required', new Enum(ContactCategory::class)],
            'phone' => ['nullable', 'string', 'max:30'],
            'whatsapp' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:255'],
            'city' => ['nullable', 'string', 'max:255'],
            'owner_id' => ['nullable', Rule::exists(User::class, 'id')->where('company_id', $company)->where('is_active', true)],
            'introduced_by_contact_id' => ['nullable', 'integer', Rule::exists(Contact::class, 'id')->where('company_id', $company)],
            'introduced_note' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'preferences' => ['nullable', 'string', 'max:2000'],
            'tags' => ['array', 'max:'.Contact::MAX_TAGS],
            'tags.*' => ['string', 'max:30'],
            'commission_terms' => ['nullable', 'string', 'max:500'],
            'customer_id' => ['nullable', 'integer', Rule::exists(Customer::class, 'id')->where('company_id', $company)->whereNull('deleted_at')],
        ];
    }

    public function messages(): array
    {
        return [
            'tags.max' => 'Use at most '.Contact::MAX_TAGS.' tags.',
            'tags.*.max' => 'Keep each tag under 30 letters.',
            'owner_id.exists' => 'Choose someone who can still sign in.',
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            $contact = $this->route('contact');

            // One contact per customer: point at the one that exists instead of making another.
            if ($this->filled('customer_id')) {
                $other = Contact::query()->where('customer_id', $this->integer('customer_id'))
                    ->when($contact, fn ($q) => $q->whereKeyNot($contact->id))->first();
                if ($other) {
                    $validator->errors()->add('customer_id', "This customer is already in Contacts as {$other->name}. Open that contact instead.");
                }
            }

            if ($contact && $this->integer('introduced_by_contact_id') === $contact->id) {
                $validator->errors()->add('introduced_by_contact_id', 'A contact cannot introduce themselves.');
            }
        }];
    }

    public function contactFields(): array
    {
        $fields = $this->safe()->except([]);
        $fields['tags'] = $fields['tags'] ?: null;

        return $fields;
    }
}
