<?php

namespace Tests\Feature;

use App\Enums\BookingItemStatus;
use App\Enums\BookingStatus;
use App\Enums\EnquiryStatus;
use App\Enums\SupplierAvailabilityType;
use App\Models\Booking;
use App\Models\BookingItem;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Enquiry;
use App\Models\Supplier;
use App\Models\SupplierAvailability;
use App\Models\Trip;
use App\Models\User;
use App\Services\SupplierAvailabilityService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class SupplierSchedulingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
    }

    private function companyUser(Company $company): User
    {
        $user = User::factory()->create(['company_id' => $company->id]);
        $user->assignRole('company_user');

        return $user;
    }

    private function bookingForCompany(Company $company): Booking
    {
        $customer = Customer::factory()->create(['company_id' => $company->id]);
        $trip = Trip::factory()->create(['company_id' => $company->id, 'customer_id' => $customer->id]);

        return Booking::factory()->create(['company_id' => $company->id, 'trip_id' => $trip->id, 'customer_id' => $customer->id]);
    }

    private function service(Booking $booking, Supplier $supplier, string $start, ?string $end = null, array $extra = []): BookingItem
    {
        return BookingItem::factory()->create([
            'company_id' => $booking->company_id, 'booking_id' => $booking->id, 'supplier_id' => $supplier->id,
            'status' => BookingItemStatus::Confirmed, 'start_at' => $start, 'end_at' => $end, ...$extra,
        ]);
    }

    private function markNotAvailable(Supplier $supplier, string $start, string $end, ?string $reason = 'Sold out'): SupplierAvailability
    {
        return SupplierAvailability::factory()->unavailable()->create([
            'company_id' => $supplier->company_id, 'supplier_id' => $supplier->id,
            'starts_on' => $start, 'ends_on' => $end, 'reason' => $reason,
        ]);
    }

    private function known(Supplier $supplier, string $start, ?string $end = null): array
    {
        return app(SupplierAvailabilityService::class)
            ->onDates(collect([$supplier]), Carbon::parse($start), Carbon::parse($end ?? $start))[$supplier->id];
    }

    // ---- Marking a supplier not available ----

    public function test_user_can_mark_a_supplier_not_available_for_one_day(): void
    {
        $company = Company::factory()->create();
        $user = $this->companyUser($company);
        $supplier = Supplier::factory()->create(['company_id' => $company->id]);

        $this->actingAs($user)->post(route('supplier-availabilities.store', $supplier), [
            'starts_on' => '2027-12-25', 'reason' => 'Sold out',
        ])->assertRedirect(route('suppliers.show', $supplier))->assertSessionHas('status');

        $notice = SupplierAvailability::sole();
        $this->assertSame(SupplierAvailabilityType::Unavailable, $notice->type);
        $this->assertSame(['2027-12-25', '2027-12-25'], [$notice->starts_on->toDateString(), $notice->ends_on->toDateString()]);
        $this->assertSame($user->id, $notice->created_by);

        $this->get(route('suppliers.show', $supplier))->assertOk()
            ->assertSee('25 Dec 2027')->assertSee('Sold out')->assertSee("Noted by {$user->name}");
    }

    public function test_hearing_the_same_no_twice_keeps_one_note(): void
    {
        $company = Company::factory()->create();
        $this->actingAs($this->companyUser($company));
        $supplier = Supplier::factory()->create(['company_id' => $company->id]);
        $url = route('supplier-availabilities.store', $supplier);

        $this->postJson($url, ['starts_on' => '2027-12-25', 'ends_on' => '2027-12-26', 'reason' => 'Sold out'])->assertCreated();
        $this->postJson($url, ['starts_on' => '2027-12-25', 'ends_on' => '2027-12-26'])->assertCreated();

        $this->assertSame('Sold out', SupplierAvailability::sole()->reason);
    }

    public function test_last_day_cannot_be_before_the_first(): void
    {
        $company = Company::factory()->create();
        $this->actingAs($this->companyUser($company));
        $supplier = Supplier::factory()->create(['company_id' => $company->id]);

        $this->postJson(route('supplier-availabilities.store', $supplier), ['starts_on' => '2027-12-25', 'ends_on' => '2027-12-24'])
            ->assertJsonValidationErrors('ends_on');
        $this->assertSame(0, SupplierAvailability::count());
    }

    public function test_cross_company_user_cannot_mark_or_clear_a_foreign_supplier(): void
    {
        $companyA = Company::factory()->create();
        $companyB = Company::factory()->create();
        $supplierB = Supplier::factory()->create(['company_id' => $companyB->id]);
        $notice = $this->markNotAvailable($supplierB, '2027-12-25', '2027-12-25');

        // Outside the tenant scope, so route-model binding cannot resolve it.
        $this->actingAs($this->companyUser($companyA));
        $this->post(route('supplier-availabilities.store', $supplierB), ['starts_on' => '2027-01-10'])->assertNotFound();
        $this->delete(route('supplier-availabilities.destroy', $notice))->assertNotFound();

        $this->assertDatabaseCount('supplier_availabilities', 1);
    }

    public function test_user_can_make_a_supplier_available_again(): void
    {
        $company = Company::factory()->create();
        $supplier = Supplier::factory()->create(['company_id' => $company->id]);
        $notice = $this->markNotAvailable($supplier, '2027-12-25', '2027-12-25');

        $this->actingAs($this->companyUser($company))->delete(route('supplier-availabilities.destroy', $notice))
            ->assertRedirect(route('suppliers.show', $supplier));

        $this->assertDatabaseCount('supplier_availabilities', 0);
        $this->assertSame('open', $this->known($supplier, '2027-12-25')['status']);
    }

    public function test_supplier_page_caps_notes_shows_the_total_and_leaves_out_past_dates(): void
    {
        $company = Company::factory()->create();
        $supplier = Supplier::factory()->create(['company_id' => $company->id]);
        foreach (range(1, 23) as $days) {
            $this->markNotAvailable($supplier, today()->addDays($days)->toDateString(), today()->addDays($days)->toDateString());
        }
        $this->markNotAvailable($supplier, today()->subDays(3)->toDateString(), today()->subDays(2)->toDateString(), 'Old news');

        $this->actingAs($this->companyUser($company))->get(route('suppliers.show', $supplier))->assertOk()
            ->assertSee('Showing the next 20 of 23.')->assertDontSee('Old news');
    }

    // ---- What we know about a supplier on given dates ----

    public function test_status_comes_from_notes_and_bookings(): void
    {
        $company = Company::factory()->create();
        $supplier = Supplier::factory()->create(['company_id' => $company->id]);
        $booking = $this->bookingForCompany($company);

        $this->assertSame('open', $this->known($supplier, '2027-12-25')['status']);

        $this->service($booking, $supplier, '2027-12-24 10:00:00', '2027-12-26 10:00:00');
        $this->assertSame(['booked', 1], array_slice(array_values($this->known($supplier, '2027-12-25')), 0, 2));
        $this->assertSame('open', $this->known($supplier, '2027-12-27')['status']);

        // A recorded "no" is the stronger fact; our own bookings stay visible next to it.
        $this->markNotAvailable($supplier, '2027-12-25', '2027-12-25');
        $this->assertSame(['unavailable', 1], array_slice(array_values($this->known($supplier, '2027-12-25')), 0, 2));
        $this->assertSame('booked', $this->known($supplier, '2027-12-24')['status']);
        $this->assertSame('unavailable', $this->known($supplier, '2027-12-24', '2027-12-25')['status']);
    }

    public function test_cancelled_work_does_not_count_and_no_end_date_means_one_day(): void
    {
        $company = Company::factory()->create();
        $supplier = Supplier::factory()->create(['company_id' => $company->id]);
        $this->service($this->bookingForCompany($company), $supplier, '2027-12-25 10:00:00', null, ['status' => BookingItemStatus::Cancelled]);
        $cancelled = $this->bookingForCompany($company);
        $cancelled->update(['status' => BookingStatus::Cancelled]);
        $this->service($cancelled, $supplier, '2027-12-25 10:00:00');

        $this->assertSame('open', $this->known($supplier, '2027-12-25')['status']);

        $this->service($this->bookingForCompany($company), $supplier, '2027-12-25 10:00:00');
        $this->assertSame('booked', $this->known($supplier, '2027-12-25')['status']);
        $this->assertSame('open', $this->known($supplier, '2028-03-01')['status']);
    }

    // ---- Booking a supplier ----

    public function test_one_hotel_takes_several_bookings_then_sells_out_and_still_only_warns(): void
    {
        $company = Company::factory()->create();
        $this->actingAs($this->companyUser($company));
        $maruti = Supplier::factory()->create(['company_id' => $company->id, 'name' => 'Hotel Maruti']);
        [$b, $a, $c] = [$this->bookingForCompany($company), $this->bookingForCompany($company), $this->bookingForCompany($company)];
        $room = fn (string $description) => [
            'description' => $description, 'supplier_id' => $maruti->id, 'start_at' => '2027-12-25', 'end_at' => '2027-12-25',
        ];

        // B takes one room, then A takes two: same hotel, same date, no fuss.
        $this->post(route('booking-items.store', $b), $room('1 room'))->assertSessionHasNoErrors()->assertSessionMissing('warning');
        $this->post(route('booking-items.store', $a), $room('2 rooms'))->assertSessionHasNoErrors()->assertSessionMissing('warning');

        // The hotel says sold out when C asks.
        $this->postJson(route('supplier-availabilities.store', $maruti), ['starts_on' => '2027-12-25', 'reason' => 'Sold out'])->assertCreated();

        $this->getJson(route('bookings.supplier-suggestions', $c).'?start_at=2027-12-25')->assertOk()
            ->assertJsonPath('groups.unavailable.0.id', $maruti->id)
            ->assertJsonPath('groups.unavailable.0.bookings', 2)
            ->assertJsonPath('groups.unavailable.0.notice.summary', '25 Dec 2027 (Sold out)');

        // Not strict: C can still be booked. Staff are told, and the booking remembers.
        $this->post(route('booking-items.store', $c), $room('1 room for C'))->assertSessionHasNoErrors()->assertSessionHas('warning');
        $saved = BookingItem::where('description', '1 room for C')->sole();
        $this->assertSame(auth()->id(), $saved->conflict_overridden_by);
        $this->assertStringContainsString('Sold out', $saved->conflict_override_reason);
        $this->get(route('bookings.show', $c))->assertOk()->assertSee('Hotel Maruti is marked not available for 25 Dec 2027 (Sold out)');
    }

    public function test_rooms_booked_before_the_hotel_sold_out_are_left_alone(): void
    {
        $company = Company::factory()->create();
        $this->actingAs($this->companyUser($company));
        $supplier = Supplier::factory()->create(['company_id' => $company->id]);
        $booking = $this->bookingForCompany($company);
        $item = $this->service($booking, $supplier, '2027-12-25', '2027-12-26');
        $this->markNotAvailable($supplier, '2027-12-25', '2027-12-28');
        $edit = fn (string $end) => $this->patch(route('booking-items.update', $item), [
            'description' => 'Updated', 'supplier_id' => $supplier->id, 'start_at' => '2027-12-25', 'end_at' => $end,
        ])->assertSessionHasNoErrors();

        $edit('2027-12-26')->assertSessionMissing('warning');
        $this->getJson(route('bookings.supplier-suggestions', $booking)."?start_at=2027-12-25&end_at=2027-12-26&exclude_item_id={$item->id}")
            ->assertJsonPath('groups.open.0.id', $supplier->id);

        // An extra night is a new ask.
        $edit('2027-12-27')->assertSessionHas('warning');
        $this->assertSame('2027-12-27', $item->fresh()->end_at->toDateString());
    }

    // ---- Cross-tenant isolation ----

    public function test_supplier_availability_is_isolated_per_company(): void
    {
        $companyA = Company::factory()->create();
        $companyB = Company::factory()->create();
        $supplierA = Supplier::factory()->create(['company_id' => $companyA->id]);
        SupplierAvailability::factory()->create(['company_id' => $companyA->id, 'supplier_id' => $supplierA->id]);

        $userB = $this->companyUser($companyB);

        $this->actingAs($userB)->get(route('suppliers.index'))->assertDontSee($supplierA->name);
    }

    // ---- Calendar ----

    public function test_calendar_renders_for_each_view(): void
    {
        $company = Company::factory()->create();
        $user = $this->companyUser($company);

        foreach (['month', 'week', 'agenda'] as $view) {
            $this->actingAs($user)->get(route('supplier-calendar', ['view' => $view]))->assertOk();
        }
    }

    public function test_calendar_shows_booking_event_and_links_to_the_booking(): void
    {
        $company = Company::factory()->create();
        $user = $this->companyUser($company);
        $supplier = Supplier::factory()->create(['company_id' => $company->id, 'name' => 'Calendar Test Supplier']);
        $booking = $this->bookingForCompany($company);

        BookingItem::factory()->create([
            'company_id' => $company->id, 'booking_id' => $booking->id, 'supplier_id' => $supplier->id,
            'status' => BookingItemStatus::Confirmed,
            'start_at' => now(), 'end_at' => now()->addDay(),
        ]);

        $this->actingAs($user)->get(route('supplier-calendar', ['show' => ['confirmed', 'pending']]))
            ->assertOk()
            ->assertSee('Calendar Test Supplier');
    }

    public function test_calendar_shows_a_multi_day_booking_on_every_day_it_spans(): void
    {
        $company = Company::factory()->create();
        $user = $this->companyUser($company);
        $supplier = Supplier::factory()->create(['company_id' => $company->id, 'name' => 'Spanning Supplier']);
        $booking = $this->bookingForCompany($company);

        $anchor = now()->startOfMonth()->addDays(2);

        BookingItem::factory()->create([
            'company_id' => $company->id, 'booking_id' => $booking->id, 'supplier_id' => $supplier->id,
            'status' => BookingItemStatus::Confirmed,
            'start_at' => $anchor->copy(), 'end_at' => $anchor->copy()->addDays(3),
        ]);

        $response = $this->actingAs($user)->get(route('supplier-calendar', ['show' => ['confirmed', 'pending'], 'date' => $anchor->toDateString()]));

        $response->assertOk();
        $eventsByDate = $response->viewData('eventsByDate');

        foreach ([0, 1, 2, 3] as $offset) {
            $this->assertTrue(
                $eventsByDate->get($anchor->copy()->addDays($offset)->toDateString(), collect())->contains(fn ($e) => str_contains($e['subtitle'], 'Spanning Supplier')),
                "Expected the spanning booking to appear on day offset {$offset}."
            );
        }
    }

    public function test_calendar_is_isolated_per_company(): void
    {
        $companyA = Company::factory()->create();
        $companyB = Company::factory()->create();
        $supplierA = Supplier::factory()->create(['company_id' => $companyA->id, 'name' => 'Company A Supplier']);
        $bookingA = $this->bookingForCompany($companyA);
        BookingItem::factory()->create([
            'company_id' => $companyA->id, 'booking_id' => $bookingA->id, 'supplier_id' => $supplierA->id,
            'status' => BookingItemStatus::Confirmed, 'start_at' => now(), 'end_at' => now()->addDay(),
        ]);

        $userB = $this->companyUser($companyB);

        $this->actingAs($userB)->get(route('supplier-calendar', ['show' => ['confirmed', 'pending']]))
            ->assertOk()
            ->assertDontSee('Company A Supplier');
    }

    // ---- Seeder idempotency ----

    public function test_demo_seed_command_is_idempotent(): void
    {
        $company = Company::factory()->create();
        $this->companyUser($company);

        $this->artisan('app:seed-supplier-scheduling-demo', ['--company' => $company->id])->assertSuccessful();
        $firstCount = Supplier::where('company_id', $company->id)->count();

        $this->artisan('app:seed-supplier-scheduling-demo', ['--company' => $company->id])->assertSuccessful();
        $secondCount = Supplier::where('company_id', $company->id)->count();

        $this->assertSame($firstCount, $secondCount);
        $this->assertGreaterThan(0, $firstCount);
    }

    public function test_directory_metrics_are_accurate_beyond_the_old_200_supplier_cap(): void
    {
        $company = Company::factory()->create();
        $user = $this->companyUser($company);

        // 220 plain suppliers with no booking/availability records at all —
        // every one of them should land in "nothing noted", not be silently
        // dropped by a bounded candidate set.
        Supplier::factory()->count(220)->for($company)->create(['is_active' => true]);

        $booked = Supplier::factory()->for($company)->create(['is_active' => true]);
        $available = Supplier::factory()->for($company)->create(['is_active' => true]);
        $unavailable = Supplier::factory()->for($company)->create(['is_active' => true]);

        $booking = $this->bookingForCompany($company);
        BookingItem::factory()->for($booking)->for($booked, 'supplier')->create([
            'company_id' => $company->id,
            'status' => BookingItemStatus::Confirmed,
            'start_at' => now(),
            'end_at' => now()->addDay(),
        ]);

        SupplierAvailability::factory()->create([
            'company_id' => $company->id,
            'supplier_id' => $available->id,
            'type' => SupplierAvailabilityType::Available,
            'starts_on' => now()->toDateString(),
            'ends_on' => now()->toDateString(),
        ]);

        SupplierAvailability::factory()->create([
            'company_id' => $company->id,
            'supplier_id' => $unavailable->id,
            'type' => SupplierAvailabilityType::Unavailable,
            'starts_on' => now()->toDateString(),
            'ends_on' => now()->toDateString(),
        ]);

        $response = $this->actingAs($user)->get(route('suppliers.index'));

        $response->assertOk();
        $response->assertViewHas('activeSuppliers', 223);
        $response->assertViewHas('bookedCount', 1);
        $response->assertViewHas('notAvailableCount', 1);
        // An old "said they are free" note changes nothing: still ask them.
        $response->assertViewHas('openCount', 221);
    }

    // ---- Live supplier suggestions ----

    public function test_supplier_suggestions_are_grouped_and_put_the_destination_first(): void
    {
        $company = Company::factory()->create();
        $user = $this->companyUser($company);
        $make = fn (string $name, ?string $place = null) => Supplier::factory()->create([
            'company_id' => $company->id, 'is_active' => true, 'name' => $name, 'operating_location' => $place,
        ]);
        $booking = $this->bookingForCompany($company);
        $elsewhere = $make('A elsewhere', 'Nowhere Town');
        $local = $make('Z local', $booking->trip->destination);
        $booked = $make('Booked');
        $soldOut = $make('Sold out');

        $this->service($this->bookingForCompany($company), $booked, '2027-02-02', '2027-02-03');
        $this->markNotAvailable($soldOut, '2027-02-03', '2027-02-10');

        $response = $this->actingAs($user)->getJson(route('bookings.supplier-suggestions', $booking).'?start_at=2027-02-02&end_at=2027-02-03')->assertOk();

        $this->assertSame([$local->id, $elsewhere->id], array_column($response->json('groups.open'), 'id'));
        $response->assertJsonPath('groups.booked.0.id', $booked->id);
        $response->assertJsonPath('groups.unavailable.0.id', $soldOut->id);
    }

    public function test_supplier_list_for_dates_keeps_everyone_and_puts_not_available_last(): void
    {
        $company = Company::factory()->create();
        $first = Supplier::factory()->create(['company_id' => $company->id, 'name' => 'Aaa Hotel']);
        $second = Supplier::factory()->create(['company_id' => $company->id, 'name' => 'Bbb Hotel']);
        $this->markNotAvailable($first, '2027-12-26', '2027-12-26', 'Sold out for Christmas');

        $response = $this->actingAs($this->companyUser($company))
            ->get(route('suppliers.index', ['available_from' => '2027-12-25', 'available_to' => '2027-12-27']))
            ->assertOk()->assertSee('Sold out for Christmas')->assertViewHas('notAvailableCount', 1)->assertViewHas('openCount', 1);

        $this->assertSame([$second->id, $first->id], $response->viewData('suppliers')->pluck('id')->all());
    }

    public function test_enquiry_links_to_suppliers_in_that_place_on_those_dates(): void
    {
        $company = Company::factory()->create();
        Supplier::factory()->create(['company_id' => $company->id, 'operating_location' => 'Ooty']);
        $enquiry = Enquiry::factory()->create([
            'company_id' => $company->id, 'customer_id' => Customer::factory()->create(['company_id' => $company->id])->id,
            'destination' => 'ooty', 'start_date' => '2027-12-25', 'end_date' => '2027-12-26', 'status' => EnquiryStatus::New,
        ]);

        $this->actingAs($this->companyUser($company))->get(route('enquiries.show', $enquiry))->assertOk()
            ->assertSee(route('suppliers.index', ['location' => 'Ooty', 'available_from' => '2027-12-25', 'available_to' => '2027-12-26']));
    }

    public function test_calendar_shows_a_supplier_marked_not_available_today(): void
    {
        $company = Company::factory()->create();
        $supplier = Supplier::factory()->create(['company_id' => $company->id, 'name' => 'Hotel Maruti']);
        $this->markNotAvailable($supplier, today()->toDateString(), today()->toDateString());

        $response = $this->actingAs($this->companyUser($company))->get(route('supplier-calendar'))->assertOk()->assertSee('Hotel Maruti');
        $this->assertCount(1, $response->viewData('todaysBlockings'));
    }

    public function test_live_supplier_suggestions_are_scoped_to_the_booking_s_company(): void
    {
        $companyA = Company::factory()->create();
        $companyB = Company::factory()->create();
        $userA = $this->companyUser($companyA);
        $bookingB = $this->bookingForCompany($companyB);

        $this->actingAs($userA)
            ->getJson(route('bookings.supplier-suggestions', $bookingB).'?start_at=2027-02-02')
            ->assertNotFound();
    }
}
