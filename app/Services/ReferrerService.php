<?php

namespace App\Services;

use App\Enums\ContactCategory;
use App\Enums\SupplierType;
use App\Models\Contact;
use App\Models\Customer;
use App\Models\Enquiry;
use App\Models\Supplier;
use Illuminate\Support\Facades\DB;

/**
 * Turns what a form chose as "who referred them" into one contact, without
 * ever making a second contact for the same customer or supplier.
 *
 * Choice values: "contact:{id}" or "customer:{id}". Ids are looked up through
 * the company scope, so another company's records are simply not found.
 */
class ReferrerService
{
    public const CONTACT = 'contact';

    public const CUSTOMER = 'customer';

    public function __construct(private FormSuggestionService $suggestions) {}

    /** @return array{0: string, 1: int}|null */
    public static function parse(?string $choice): ?array
    {
        if (! is_string($choice) || ! preg_match('/^(contact|customer):(\d{1,18})$/', $choice, $match)) {
            return null;
        }

        return [$match[1], (int) $match[2]];
    }

    public static function choiceFor(Contact $contact): string
    {
        return self::CONTACT.':'.$contact->id;
    }

    /** The contact a choice already points at, without creating anything. Null when it is a customer with no contact yet. */
    public function existing(string $choice): ?Contact
    {
        [$kind, $id] = self::parse($choice) ?? [null, null];

        return match ($kind) {
            self::CONTACT => Contact::query()->find($id),
            self::CUSTOMER => Contact::query()->where('customer_id', $id)->first(),
            default => null,
        };
    }

    /** The customer a choice names directly or through its contact. */
    public function customerIdOf(string $choice): ?int
    {
        [$kind, $id] = self::parse($choice) ?? [null, null];

        return $kind === self::CUSTOMER ? $id : $this->existing($choice)?->customer_id;
    }

    /**
     * The contact for a choice, creating the customer's linked contact the
     * first time a customer refers someone. Safe when two people save at once:
     * the unique (company, customer) index decides, and the loser reuses it.
     */
    public function resolve(string $choice): ?Contact
    {
        [$kind, $id] = self::parse($choice) ?? [null, null];

        if ($kind === self::CONTACT) {
            return Contact::query()->find($id);
        }

        if ($kind !== self::CUSTOMER || ! ($customer = Customer::query()->find($id))) {
            return null;
        }

        return $this->forCustomer($customer, ContactCategory::PastCustomer);
    }

    public function forCustomer(Customer $customer, ContactCategory $category = ContactCategory::PastCustomer): Contact
    {
        return DB::transaction(fn () => Contact::query()->createOrFirst(
            ['customer_id' => $customer->id],
            [
                'name' => $customer->name,
                'category' => $category,
                'phone' => $customer->phone,
                'whatsapp' => $customer->whatsapp,
                'email' => $customer->email,
                'city' => $customer->city,
                ...($customer->owner?->is_active ? ['owner_id' => $customer->owner_id] : []),
            ],
        ));
    }

    public function forSupplier(Supplier $supplier): Contact
    {
        return DB::transaction(fn () => Contact::query()->createOrFirst(
            ['supplier_id' => $supplier->id],
            [
                'name' => $supplier->name,
                'category' => $supplier->type === SupplierType::Transport ? ContactCategory::Transport : ContactCategory::Hotel,
                'phone' => $supplier->phone,
                'whatsapp' => $supplier->whatsapp,
                'email' => $supplier->email,
            ],
        ));
    }

    /**
     * A contact typed in on the enquiry or lead form. A phone number already
     * saved for a contact means that contact; one saved for a customer means
     * that customer's contact. Only a new number makes a new contact.
     */
    public function quickAdd(string $name, ?string $phone, ContactCategory $category): Contact
    {
        if ($found = $this->matchPhone($phone)) {
            return $found;
        }

        return Contact::create(['name' => $name, 'phone' => $phone ?: null, 'category' => $category]);
    }

    /** An existing contact (or customer's contact) with this phone number, if any. */
    public function matchPhone(?string $phone): ?Contact
    {
        $digits = substr(preg_replace('/\D/', '', (string) $phone), -10);

        if (strlen($digits) < 7) {
            return null;
        }

        $contact = Contact::query()
            ->whereRaw(FormSuggestionService::digitsOf('phone').' LIKE ?', ["%{$digits}"])
            ->oldest('id')->first();

        if ($contact) {
            return $contact;
        }

        $customer = $this->suggestions->customersWithPhone($phone)->first();

        return $customer ? $this->forCustomer($customer) : null;
    }

    /** Contacts and customers for the "who referred them" picker. Inactive contacts are left out. */
    public function lookup(string $search = '', int $limit = 8): array
    {
        $contacts = Contact::query()->active()
            ->when($search !== '', fn ($q) => $q->search($search))
            ->withCount('referredEnquiries');

        $customers = Customer::query()->whereDoesntHave('contact')
            ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q
                ->whereLike('name', "%{$search}%")
                ->when(strlen(preg_replace('/\D/', '', $search)) >= 3, fn ($q) => $q
                    ->orWhereRaw(FormSuggestionService::digitsOf('phone').' LIKE ?', ['%'.preg_replace('/\D/', '', $search).'%']))));

        $contactTotal = (clone $contacts)->count();
        $customerTotal = $search === '' ? 0 : (clone $customers)->count();

        // With nothing typed, the people who send the most work come first.
        $shownContacts = $contacts->orderByDesc('referred_enquiries_count')->orderBy('name')->limit($limit)->get();
        $shownCustomers = $search === '' ? collect() : $customers->orderBy('name')->limit(max(0, $limit - $shownContacts->count()) ?: 3)->get();

        return [
            'total' => $contactTotal + $customerTotal,
            'items' => $shownContacts->map($this->contactItem(...))
                ->concat($shownCustomers->map(fn (Customer $customer) => [
                    'id' => self::CUSTOMER.':'.$customer->id,
                    'title' => $customer->name,
                    'meta' => collect(['Customer', $customer->phone, $customer->city])->filter()->implode(' · '),
                ]))->values(),
        ];
    }

    public function contactItem(Contact $contact): array
    {
        return [
            'id' => self::choiceFor($contact),
            'title' => $contact->name,
            'meta' => collect([
                $contact->category->label(),
                $contact->organisation,
                $contact->phone,
                isset($contact->referred_enquiries_count) && $contact->referred_enquiries_count
                    ? $contact->referred_enquiries_count.' '.str('referral')->plural($contact->referred_enquiries_count) : null,
                $contact->is_active ? null : 'Inactive',
            ])->filter()->implode(' · '),
        ];
    }

    /** What the referral section of a form needs. `choice` is what the form opens with. */
    public function formData(?string $choice): array
    {
        return [
            'initial' => $this->lookup(),
            'selected' => $choice ? $this->selectedItem($choice) : null,
            'campaigns' => $this->suggestions->values(Enquiry::class, 'campaign'),
        ];
    }

    /** The picker's card for a choice; inactive contacts still show, so a saved referral is not lost on edit. */
    public function selectedItem(string $choice): ?array
    {
        [$kind, $id] = self::parse($choice) ?? [null, null];

        if ($kind === self::CONTACT) {
            $contact = Contact::query()->withCount('referredEnquiries')->find($id);

            return $contact ? $this->contactItem($contact) : null;
        }

        if ($kind === self::CUSTOMER && ($customer = Customer::query()->find($id))) {
            if ($contact = $customer->contact) {
                return $this->contactItem($contact);
            }

            return ['id' => $choice, 'title' => $customer->name, 'meta' => collect(['Customer', $customer->phone])->filter()->implode(' · ')];
        }

        return null;
    }
}
