<?php

namespace App\Services;

use App\Enums\BookingStatus;
use App\Enums\SupplierType;
use App\Enums\TripStatus;
use App\Models\Contact;
use App\Models\Customer;
use App\Models\Enquiry;
use App\Models\Lead;
use App\Models\Supplier;
use App\Models\Trip;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * What the new and edit forms offer before anyone types: the company's own
 * destinations and places, its recent records, and possible duplicates.
 * Every list is capped, and every query is company-scoped by the models.
 */
class FormSuggestionService
{
    private const PICKER_LIMIT = 8;

    private const HOTEL_LIMIT = 12;

    public function __construct(private SupplierAvailabilityService $availability) {}

    /** SQL for a phone column, digits only, so "+91 98450-12345" and "9845012345" compare equal. */
    public static function digitsOf(string $column): string
    {
        return "REPLACE(REPLACE(REPLACE(REPLACE(REPLACE({$column}, ' ', ''), '-', ''), '+', ''), '(', ''), ')', '')";
    }

    /** Destinations this company sells, most used first. */
    public function destinations(): Collection
    {
        return collect([Trip::class, Enquiry::class, Lead::class])
            ->flatMap(fn (string $model) => $this->valueCounts($model, 'destination'))
            ->groupBy(fn ($row) => mb_strtolower(trim($row->value)))
            ->sortByDesc(fn (Collection $rows) => $rows->sum('uses'))
            ->map(fn (Collection $rows) => trim($rows->first()->value))
            ->values()
            ->take(40);
    }

    /** Values already used in one column, most used first. */
    public function values(string $model, string $column): Collection
    {
        return $this->valueCounts($model, $column)->pluck('value');
    }

    private function valueCounts(string $model, string $column): Collection
    {
        return $model::query()->toBase()
            ->whereNotNull($column)->where($column, '!=', '')
            ->groupBy($column)
            ->selectRaw("{$column} as value, count(*) as uses")
            ->orderByDesc('uses')->orderBy($column)
            ->limit(40)
            ->get();
    }

    /** @return array{items: Collection, total: int} */
    public function customers(string $search = ''): array
    {
        $query = Customer::query()->when($search !== '', fn (Builder $query) => $this->matchPerson($query, $search));

        return [
            'total' => $query->count(),
            'items' => $query->latest('id')->limit(self::PICKER_LIMIT)->get()->map($this->customerItem(...)),
        ];
    }

    /**
     * The customer a form opens with. After a failed save, what the person
     * last chose wins over the one the page was opened for.
     */
    public function chosenCustomer(Request $request, ?Customer $preset): ?Customer
    {
        return $request->session()->hasOldInput()
            ? Customer::query()->whereKey((int) $request->old('customer_id'))->first()
            : $preset;
    }

    public function customerItem(Customer $customer): array
    {
        return [
            'id' => $customer->id,
            'title' => $customer->name,
            'meta' => collect([$customer->phone, $customer->city])->filter()->implode(' · '),
        ];
    }

    /**
     * Trips that can become a booking. Trips still waiting for one come
     * first; already booked trips stay findable but are labelled.
     *
     * @return array{items: Collection, total: int}
     */
    public function trips(string $search = '', ?int $customerId = null): array
    {
        $query = Trip::query()
            ->where('status', '!=', TripStatus::Cancelled)
            ->when($customerId, fn (Builder $query) => $query->where('customer_id', $customerId))
            ->when($search === '', fn (Builder $query) => $query->whereDoesntHave('bookings', $this->live(...)))
            ->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $query) => $query
                ->whereLike('destination', "%{$search}%")
                ->orWhereHas('customer', fn (Builder $query) => $this->matchPerson($query, $search))));

        $total = $query->count();

        $trips = $query
            ->with(['customer', 'bookings' => $this->live(...)])
            ->withExists(['bookings as is_booked' => $this->live(...)])
            ->orderBy('is_booked')
            ->latest('id')
            ->limit(self::PICKER_LIMIT)
            ->get();

        return ['total' => $total, 'items' => $trips->map($this->tripItem(...))];
    }

    public function tripItem(Trip $trip): array
    {
        $booking = $trip->bookings->first(fn ($booking) => $booking->status !== BookingStatus::Cancelled);

        $dates = match (true) {
            ! $trip->start_date => 'No dates yet',
            ! $trip->end_date => $trip->start_date->format('j M Y'),
            default => $trip->start_date->format('j M').' to '.$trip->end_date->format('j M Y'),
        };

        $people = $trip->travellers_count
            ? $trip->travellers_count.' '.str('traveller')->plural($trip->travellers_count)
            : null;

        return [
            'id' => $trip->id,
            'title' => $trip->destination,
            'meta' => collect([$trip->customer?->name, $dates, $people])->filter()->implode(' · '),
            'customer_id' => $trip->customer_id,
            'customer' => $trip->customer?->name,
            'dates' => $trip->start_date ? $dates : null,
            'people' => $people,
            'booked' => $booking ? ['label' => "Booking #{$booking->number}", 'url' => route('bookings.show', $booking)] : null,
        ];
    }

    /**
     * Active hotels at a place, or by name when something is searched for.
     * "Ooty" also finds hotels for "Ooty and Coonoor", and the other way round.
     * With dates, each says what we know about it then; nothing is left out.
     *
     * @return array{items: Collection, total: int}
     */
    public function hotels(string $place, string $search = '', ?Carbon $from = null, ?Carbon $to = null): array
    {
        $hotels = Supplier::query()->where('type', SupplierType::Hotel)->where('is_active', true);

        if ($search !== '') {
            $hotels->where(fn (Builder $query) => $query->whereLike('name', "%{$search}%")->orWhereLike('operating_location', "%{$search}%"));
        } else {
            $wanted = mb_strtolower($place);
            $hotels->whereIn('operating_location', (clone $hotels)->whereNotNull('operating_location')->distinct()->pluck('operating_location')
                ->filter(function (string $location) use ($wanted) {
                    $location = mb_strtolower(trim($location));

                    return $location !== '' && $wanted !== '' && (str_contains($wanted, $location) || str_contains($location, $wanted));
                }));
        }

        $total = $hotels->count();
        $found = $hotels->orderBy('name')->limit(self::HOTEL_LIMIT)->get();

        return [
            'total' => $total,
            'items' => $this->hotelItems($found, $from, $to)->sortBy(fn (array $item) => $item['free'] ? 0 : 1)->values(),
        ];
    }

    /** Hotels ticked on the form: what was sent last wins over what is saved. */
    public function chosenHotels(Request $request, ?Enquiry $enquiry = null): Collection
    {
        $hotels = $request->session()->hasOldInput()
            ? Supplier::query()->where('type', SupplierType::Hotel)->orderBy('name')
                ->whereKey(collect($request->old('hotel_ids'))->filter(fn ($id) => is_numeric($id))->map(fn ($id) => (int) $id)->all())->get()
            : ($enquiry?->hotels ?? collect());

        return $hotels->map(fn (Supplier $hotel) => $this->hotelItem($hotel))->values();
    }

    /** Hotels the customer asked for, with what we know about them on the dates. */
    public function askedHotels(Enquiry $enquiry, ?Carbon $from = null, ?Carbon $to = null): Collection
    {
        return $this->hotelItems($enquiry->hotels, $from, $to)->map(fn (array $item) => [...$item, 'asked' => true]);
    }

    /** The same details for hotels a form already shows, wherever they are. */
    public function hotelsById(array $ids, ?Carbon $from = null, ?Carbon $to = null): Collection
    {
        return $this->hotelItems(Supplier::query()->where('type', SupplierType::Hotel)->whereKey($ids)->orderBy('name')->get(), $from, $to);
    }

    private function hotelItems(Collection $hotels, ?Carbon $from, ?Carbon $to): Collection
    {
        $known = $from ? $this->availability->onDates($hotels, $from, $to ?? $from) : collect();

        return $hotels->map(fn (Supplier $hotel) => $this->hotelItem($hotel, $known->get($hotel->id)))->values()->toBase();
    }

    private function hotelItem(Supplier $hotel, ?array $known = null): array
    {
        $notice = $known['notice'] ?? null;
        $bookings = $known['bookings'] ?? 0;

        return [
            'id' => $hotel->id,
            'name' => $hotel->name,
            'location' => $hotel->operating_location,
            'category' => $hotel->hotel_category,
            'free' => $notice === null,
            'note' => match (true) {
                $notice !== null => ($notice->reason ?: 'Not available').', '.$notice->datesLabel(),
                $bookings > 0 => $bookings.' '.str('booking')->plural($bookings).' with you then',
                default => null,
            },
        ];
    }

    /**
     * Existing records that share this phone number (or supplier name).
     * `except` is the record being edited: it never duplicates itself.
     */
    public function duplicates(string $kind, string $phone, string $name, ?int $except = null): Collection
    {
        $lead = $kind === 'lead' && $except ? Lead::query()->find($except) : null;
        $customerId = $kind === 'customer' ? $except : $lead?->customer_id;
        $found = collect();
        $digits = substr(preg_replace('/\D/', '', $phone), -10);

        if ($kind === 'contact') {
            if (strlen($digits) < 7) {
                return $found;
            }
            $contacts = $this->byDigits(Contact::query()->when($except, fn (Builder $query) => $query->whereKeyNot($except)), $digits)->limit(2)->get();

            // A customer or supplier with the number is the same person: link, do not copy.
            return $contacts->map(fn (Contact $contact) => [
                'kind' => $contact->is_active ? 'Contact' : 'Inactive contact', 'name' => $contact->name,
                'url' => route('contacts.show', $contact), 'choice' => $contact->is_active ? 'contact:'.$contact->id : null,
            ])
                ->concat($this->byDigits(Customer::query()->whereNotIn('id', $contacts->pluck('customer_id')->filter()), $digits)->limit(2)->get()
                    ->map(fn (Customer $customer) => ['kind' => 'Customer', 'id' => $customer->id, 'name' => $customer->name, 'url' => route('customers.show', $customer), 'choice' => 'customer:'.$customer->id]))
                ->concat($this->byDigits(Supplier::query()->whereNotIn('id', $contacts->pluck('supplier_id')->filter()), $digits)->limit(1)->get()
                    ->map(fn (Supplier $supplier) => ['kind' => 'Supplier', 'name' => $supplier->name, 'url' => route('suppliers.show', $supplier)]))
                ->values();
        }

        if ($kind === 'supplier') {
            if (strlen($digits) >= 7) {
                $found = $found->concat($this->byDigits(Supplier::query()->when($except, fn (Builder $query) => $query->whereKeyNot($except)), $digits)->limit(3)->get());
            }
            if (mb_strlen($name) >= 3) {
                $found = $found->concat(Supplier::query()->when($except, fn (Builder $query) => $query->whereKeyNot($except))->whereLike('name', $name)->limit(3)->get());
            }

            return $found->unique('id')->take(3)->values()
                ->map(fn (Supplier $supplier) => ['kind' => 'Supplier', 'name' => $supplier->name, 'url' => route('suppliers.show', $supplier)]);
        }

        if (strlen($digits) < 7) {
            return $found;
        }

        return $found
            ->concat($this->byDigits(Customer::query()->when($customerId, fn (Builder $query) => $query->whereKeyNot($customerId)), $digits)->latest('id')->limit(2)->get()
                ->map(fn (Customer $customer) => ['kind' => 'Customer', 'id' => $customer->id, 'name' => $customer->name, 'url' => route('customers.show', $customer)]))
            ->concat($this->byDigits(Lead::query()->whereNull('customer_id')->when($lead, fn (Builder $query) => $query->whereKeyNot($lead->id)), $digits)->latest('id')->limit(2)->get()
                ->map(fn (Lead $lead) => ['kind' => 'Lead', 'name' => $lead->name, 'url' => route('leads.show', $lead)]))
            ->values();
    }

    /**
     * Customers whose number is the same once spaces and country code are
     * ignored. Short numbers must match in full.
     */
    public function customersWithPhone(string $phone): Collection
    {
        $digits = preg_replace('/\D/', '', $phone);

        if (strlen($digits) < 7) {
            return collect();
        }

        return $this->byDigits(Customer::query(), substr($digits, -10))->oldest('id')->get()
            ->filter(function (Customer $customer) use ($digits) {
                $theirs = preg_replace('/\D/', '', $customer->phone);

                return $theirs === $digits || (strlen($theirs) >= 10 && strlen($digits) >= 10);
            })
            ->values();
    }

    private function live($query): void
    {
        $query->where('status', '!=', BookingStatus::Cancelled);
    }

    private function matchPerson(Builder $query, string $search): void
    {
        $digits = preg_replace('/\D/', '', $search);

        $query->where(fn (Builder $query) => $query
            ->whereLike('name', "%{$search}%")
            ->when(strlen($digits) >= 3, fn (Builder $query) => $query->orWhereRaw(self::digitsOf('phone').' LIKE ?', ["%{$digits}%"])));
    }

    private function byDigits(Builder $query, string $digits): Builder
    {
        return $query->whereRaw(self::digitsOf('phone').' LIKE ?', ["%{$digits}"]);
    }
}
