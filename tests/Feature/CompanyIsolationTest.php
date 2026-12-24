<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\BookingChecklistItem;
use App\Models\BookingItem;
use App\Models\Company;
use App\Models\Contact;
use App\Models\ContactInteraction;
use App\Models\CreditNote;
use App\Models\Customer;
use App\Models\CustomerPayment;
use App\Models\CustomerRefund;
use App\Models\Enquiry;
use App\Models\FollowUp;
use App\Models\Invoice;
use App\Models\Itinerary;
use App\Models\ItineraryDay;
use App\Models\ItineraryItem;
use App\Models\ItineraryTemplate;
use App\Models\Lead;
use App\Models\Quotation;
use App\Models\QuotationLineItem;
use App\Models\QuotationVersion;
use App\Models\ReferralCommission;
use App\Models\Supplier;
use App\Models\SupplierAvailability;
use App\Models\SupplierPayment;
use App\Models\Traveller;
use App\Models\Trip;
use App\Models\TripDocument;
use App\Models\User;
use App\Services\OwnershipService;
use App\Support\RecordKey;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route as RegisteredRoute;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** One company can never reach another company's records, by any address. */
class CompanyIsolationTest extends TestCase
{
    use RefreshDatabase;

    /** Addresses protected by a long random token instead of a login, or without a record. */
    private const NOT_RECORDS = ['token', 'date', 'type', 'path'];

    private Company $mine;

    private Company $theirs;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake(TripDocument::DISK);

        $this->seed(RolesAndPermissionsSeeder::class);
        [$this->mine, $this->theirs] = [Company::factory()->create(), Company::factory()->create()];
    }

    private function user(Company $company, string $role = 'company_admin'): User
    {
        $user = User::factory()->create(['company_id' => $company->id]);

        return $user->assignRole($role);
    }

    /** One record of every kind, all belonging to one company, by route parameter. */
    private function recordsOf(Company $company): array
    {
        $make = fn (string $model, array $attributes = []) => $model::factory()->create(['company_id' => $company->id, ...$attributes]);

        $customer = $make(Customer::class);
        $enquiry = $make(Enquiry::class, ['customer_id' => $customer->id]);
        $trip = $make(Trip::class, ['customer_id' => $customer->id]);
        $booking = $make(Booking::class, ['customer_id' => $customer->id, 'trip_id' => $trip->id]);
        $supplier = $make(Supplier::class);
        $service = $make(BookingItem::class, ['booking_id' => $booking->id, 'supplier_id' => $supplier->id]);
        $itinerary = $make(Itinerary::class, ['trip_id' => $trip->id]);
        $day = $make(ItineraryDay::class, ['itinerary_id' => $itinerary->id]);
        $version = $make(QuotationVersion::class, ['quotation_id' => $make(Quotation::class, ['trip_id' => $trip->id])->id, 'status' => 'sent']);

        return [
            'company' => $company,
            'user' => $this->user($company, 'company_user'),
            'customer' => $customer,
            'enquiry' => $enquiry,
            'trip' => $trip,
            'booking' => $booking,
            'supplier' => $supplier,
            'bookingItem' => $service,
            'itinerary' => $itinerary,
            'itineraryDay' => $day,
            'quotationVersion' => $version,
            'lead' => $make(Lead::class),
            'itineraryItem' => $make(ItineraryItem::class, ['itinerary_day_id' => $day->id]),
            'itineraryTemplate' => $make(ItineraryTemplate::class),
            'quotationLineItem' => $make(QuotationLineItem::class, ['quotation_version_id' => $version->id]),
            'supplierAvailability' => $make(SupplierAvailability::class, ['supplier_id' => $supplier->id]),
            'supplierPayment' => $make(SupplierPayment::class, ['booking_item_id' => $service->id]),
            'customerPayment' => $make(CustomerPayment::class, ['booking_id' => $booking->id]),
            'customerRefund' => $make(CustomerRefund::class, ['booking_id' => $booking->id]),
            'tripDocument' => tap($make(TripDocument::class, ['trip_id' => $trip->id]), fn (TripDocument $document) => Storage::disk(TripDocument::DISK)->put($document->path, '%PDF-1.4')),
            'invoice' => $invoice = $make(Invoice::class, ['booking_id' => $booking->id]),
            'creditNote' => $make(CreditNote::class, ['invoice_id' => $invoice->id]),
            'bookingChecklistItem' => $make(BookingChecklistItem::class, ['booking_id' => $booking->id]),
            'traveller' => $make(Traveller::class, ['trip_id' => $trip->id]),
            'followUp' => $make(FollowUp::class, ['followupable_type' => Customer::class, 'followupable_id' => $customer->id]),
            'contact' => $contact = $make(Contact::class),
            'contactInteraction' => $make(ContactInteraction::class, ['contact_id' => $contact->id]),
            'referralCommission' => $make(ReferralCommission::class, ['contact_id' => $contact->id, 'enquiry_id' => $enquiry->id]),
        ];
    }

    /** @return array<int, RegisteredRoute> every address of this app that names a record */
    private function recordRoutes(): array
    {
        return array_filter(Route::getRoutes()->getRoutes(), fn (RegisteredRoute $route) => $route->getName() !== null
            && str_starts_with($route->getActionName(), 'App\\')
            && array_diff($route->parameterNames(), self::NOT_RECORDS) !== []);
    }

    public function test_no_address_opens_or_changes_a_record_of_another_company(): void
    {
        $records = $this->recordsOf($this->theirs);
        $before = array_map(fn (Model $record) => $record->fresh()->getAttributes(), $records);
        $routes = $this->recordRoutes();

        $this->assertGreaterThan(70, count($routes));

        foreach (['company_admin', 'company_user'] as $role) {
            $this->actingAs($this->user($this->mine, $role));

            foreach ($routes as $route) {
                foreach ($this->parametersFor($route, $records) as $parameters) {
                    $method = Arr::first($route->methods());
                    $status = $this->call($method, route($route->getName(), $parameters))->getStatusCode();

                    $this->assertContains($status, [403, 404], "{$role} got {$status} from {$method} {$route->uri()}");
                }
            }
        }

        $this->assertEquals($before, array_map(fn (Model $record) => $record->fresh()?->getAttributes(), $records));
    }

    public function test_the_same_addresses_work_for_the_company_that_owns_the_records(): void
    {
        $records = $this->recordsOf($this->theirs);
        $this->actingAs($this->user($this->theirs));

        foreach ($this->recordRoutes() as $route) {
            if (! in_array('GET', $route->methods(), true) || $route->getName() === 'trips.itinerary.print' || in_array('company', $route->parameterNames(), true)) {
                continue;
            }

            foreach ($this->parametersFor($route, $records) as $parameters) {
                $status = $this->get(route($route->getName(), $parameters))->getStatusCode();

                $this->assertContains($status, [200, 302], "Owner got {$status} from {$route->uri()}");
            }
        }
    }

    private function parametersFor(RegisteredRoute $route, array $records): array
    {
        if ($route->getName() === 'owners.update') {
            return collect(OwnershipService::TYPES)->keys()->map(fn (string $type) => [
                'type' => $type,
                'key' => collect($records)->first(fn (Model $record) => $record instanceof (OwnershipService::TYPES[$type]))->getRouteKey(),
            ])->all();
        }

        $missing = array_diff($route->parameterNames(), array_keys($records));
        $this->assertSame([], $missing, "Add a record for {$route->uri()} to recordsOf().");

        return [Arr::only($records, $route->parameterNames())];
    }

    public function test_addresses_hide_record_numbers_and_refuse_them(): void
    {
        $customer = Customer::factory()->create(['company_id' => $this->mine->id]);
        $this->actingAs($this->user($this->mine));

        $address = route('customers.show', $customer);
        $this->assertMatchesRegularExpression('#/customers/[A-Za-z0-9_-]{22}$#', $address);
        $this->get($address)->assertOk();

        $this->get("/customers/{$customer->id}")->assertNotFound();
        $this->get('/customers/99999999999999999999999')->assertNotFound();
        $this->get(route('enquiries.create', ['customer_id' => $customer->id]))->assertNotFound();
    }

    public function test_a_key_cannot_be_changed_or_used_for_another_kind_of_record(): void
    {
        $key = RecordKey::encode(Customer::class, 7);

        $this->assertSame(7, RecordKey::decode(Customer::class, $key));
        $this->assertNull(RecordKey::decode(Booking::class, $key));
        $this->assertNull(RecordKey::decode(Customer::class, strrev($key)));
        $this->assertNull(RecordKey::decode(Customer::class, '7'));
        $this->assertNull(RecordKey::decode(Customer::class, [$key]));
        $this->assertNull(RecordKey::decode(Customer::class, null));

        // The last letter carries spare bits: only one spelling may work.
        foreach (str_split('ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789-_') as $letter) {
            $other = substr($key, 0, -1).$letter;
            $this->assertSame($other === $key ? 7 : null, RecordKey::decode(Customer::class, $other));
        }
    }

    public function test_links_survive_a_new_app_key(): void
    {
        $key = RecordKey::encode(Customer::class, 7);
        $old = config('app.key');

        config(['app.key' => 'base64:'.base64_encode(random_bytes(32))]);
        $this->assertNull(RecordKey::decode(Customer::class, $key));

        config(['app.previous_keys' => [$old]]);
        $this->assertSame(7, RecordKey::decode(Customer::class, $key));
    }

    public function test_each_company_counts_its_own_records(): void
    {
        $this->recordsOf($this->theirs);
        $this->recordsOf($this->theirs);

        $this->actingAs($this->user($this->mine));
        $trip = Trip::factory()->create(['company_id' => $this->mine->id, 'customer_id' => Customer::factory()->create(['company_id' => $this->mine->id])->id]);

        foreach ([1, 2] as $number) {
            $booking = Booking::factory()->create(['company_id' => $this->mine->id, 'customer_id' => $trip->customer_id, 'trip_id' => $trip->id]);
            $this->assertSame($number, $booking->number);
            $this->followingRedirects()->get(route('bookings.show', $booking))->assertOk()->assertSee("booking #{$number}");
        }

        $this->get(route('trips.index', ['q' => '#2']))->assertOk()
            ->assertViewHas('trips', fn ($found) => $found->pluck('id')->contains($booking->trip_id));

        // A deleted record keeps its number, so papers never point at a different trip.
        $trip->delete();
        $this->assertSame(2, Trip::factory()->create(['company_id' => $this->mine->id, 'customer_id' => $trip->customer_id])->number);
    }
}
