<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Enquiry;
use App\Models\Lead;
use App\Models\Supplier;
use App\Models\Trip;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use DOMDocument;
use DOMElement;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** The edit pages: saving what is on screen must never lose or invent anything. */
class EditFormsTest extends TestCase
{
    use RefreshDatabase;

    private array $own;

    private Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        $this->travelTo('2026-12-13 12:00:00');
        $this->own = ['company_id' => Company::factory()->create()->id];
        $user = User::factory()->create($this->own);
        $user->assignRole('company_user');
        $this->actingAs($user);
        $this->customer = Customer::factory()->create([...$this->own, 'phone' => '9845012345']);
    }

    /** What a browser would send for the form as it stands. */
    private function formData(string $url): array
    {
        $dom = new DOMDocument;
        @$dom->loadHTML('<?xml encoding="utf-8">'.$this->get($url)->assertOk()->getContent());
        $form = collect($dom->getElementsByTagName('form'))->first(fn (DOMElement $form) => $form->hasAttribute('data-fm'));
        $data = [];

        foreach (['input', 'textarea', 'select'] as $tag) {
            foreach ($form->getElementsByTagName($tag) as $el) {
                if (! $el->getAttribute('name') || (in_array($el->getAttribute('type'), ['radio', 'checkbox'], true) && ! $el->hasAttribute('checked'))) {
                    continue;
                }
                $data[$el->getAttribute('name')] = match ($tag) {
                    'input' => $el->getAttribute('value'),
                    'textarea' => $el->textContent,
                    'select' => collect($el->getElementsByTagName('option'))->first(fn (DOMElement $option) => $option->hasAttribute('selected'))?->getAttribute('value') ?? '',
                };
            }
        }

        return $data;
    }

    private function record(string $kind, bool $full): Model
    {
        $mine = [...$this->own, 'customer_id' => $this->customer->id];

        return match ($kind) {
            'lead' => Lead::factory()->create([...$this->own, 'source' => 'referral', ...($full
                ? ['status' => 'lost', 'lost_reason' => "Price\nand dates", 'destination' => 'Goa', 'travel_month' => '2026-03-01', 'travellers_count' => 4, 'budget' => 1234.5, 'notes' => 'Window "seat"']
                : ['status' => 'new', 'destination' => null, 'travel_month' => null, 'travellers_count' => null, 'budget' => null, 'notes' => null])]),
            'customer' => Customer::factory()->create([...$this->own, 'name' => "Anu O'Neil", ...($full
                ? ['email' => 'a@example.test', 'whatsapp' => '999', 'city' => 'Kochi', 'country' => 'India', 'notes' => 'Veg']
                : ['email' => null, 'whatsapp' => null, 'city' => null, 'country' => null, 'notes' => null])]),
            'enquiry' => Enquiry::factory()->create([...$mine, 'destination' => 'Bali', ...($full
                ? ['status' => 'cancelled', 'lost_reason' => 'Visa', 'travel_month' => '2026-02-01', 'start_date' => '2026-02-03', 'end_date' => '2026-02-09', 'adults' => 2, 'children' => 1, 'budget' => 90000, 'hotel_category' => 'Tree house', 'meal_plan' => 'Breakfast', 'transport_required' => true, 'notes' => 'x']
                : ['status' => 'new', 'travel_month' => null, 'start_date' => null, 'end_date' => null, 'adults' => null, 'children' => null, 'budget' => null, 'hotel_category' => null, 'meal_plan' => null, 'transport_required' => null, 'notes' => null])]),
            'trip' => Trip::factory()->create([...$mine, 'destination' => 'Leh', ...($full
                ? ['status' => 'completed', 'start_date' => '2026-05-01', 'end_date' => '2026-05-06', 'travellers_count' => 3]
                : ['status' => 'planning', 'start_date' => null, 'end_date' => null, 'travellers_count' => null])]),
            'supplier' => Supplier::factory()->create([...$this->own, ...($full
                ? ['type' => 'guide', 'operating_location' => 'Munnar', 'phone' => '1', 'whatsapp' => '2', 'email' => 'g@example.test', 'payment_terms' => 'Net 9', 'notes' => 'n', 'is_active' => false]
                : ['type' => null, 'operating_location' => null, 'phone' => null, 'whatsapp' => null, 'email' => null, 'payment_terms' => null, 'notes' => null, 'is_active' => true])]),
        };
    }

    public static function pages(): array
    {
        return collect(['lead' => 'leads', 'customer' => 'customers', 'enquiry' => 'enquiries', 'trip' => 'trips', 'supplier' => 'suppliers'])
            ->flatMap(fn ($route, $kind) => ["{$kind}, filled in" => [$kind, $route, true], "{$kind}, almost empty" => [$kind, $route, false]])->all();
    }

    #[DataProvider('pages')]
    public function test_saving_without_changes_changes_nothing(string $kind, string $route, bool $full): void
    {
        $record = $this->record($kind, $full);
        $before = collect($record->fresh()->getAttributes())->except('updated_at')->all();

        $this->post(route("{$route}.update", $record), $this->formData(route("{$route}.edit", $record)))
            ->assertSessionHasNoErrors()->assertRedirect(route("{$route}.show", $record));

        $this->assertEquals($before, collect($record->fresh()->getAttributes())->except('updated_at')->all());
    }

    public function test_transport_can_be_changed_back(): void
    {
        $enquiry = $this->record('enquiry', true);
        $data = $this->formData(route('enquiries.edit', $enquiry));

        $this->post(route('enquiries.update', $enquiry), [...$data, 'transport_required' => '0'])->assertSessionHasNoErrors();
        $this->assertFalse($enquiry->fresh()->transport_required);

        $this->post(route('enquiries.update', $enquiry), [...$data, 'transport_required' => ''])->assertSessionHasNoErrors();
        $this->assertNull($enquiry->fresh()->transport_required);
    }

    public function test_a_failed_save_keeps_what_was_typed_and_shows_the_reason_box(): void
    {
        $lead = $this->record('lead', false);
        $edit = route('leads.edit', $lead);

        $this->assertMatchesRegularExpression('/data-need="lost"\s+hidden/', $this->get($edit)->assertOk()->getContent());
        $this->from($edit)->post(route('leads.update', $lead), [...$this->formData($edit), 'status' => 'lost', 'destination' => 'Ooty'])
            ->assertRedirect($edit)->assertSessionHasErrors('lost_reason');
        $kept = $this->formData($edit);
        $this->assertSame(['lost', 'Ooty'], [$kept['status'], $kept['destination']]);
    }

    public function test_the_record_being_edited_is_not_its_own_duplicate(): void
    {
        $lookup = fn (array $query) => $this->getJson(route('duplicates.lookup', $query))->assertOk();
        $lead = Lead::factory()->create([...$this->own, 'phone' => '9845012345']);
        $supplier = Supplier::factory()->create([...$this->own, 'name' => 'Blue Cabs', 'phone' => '9000000001']);

        $lookup(['kind' => 'customer', 'phone' => '9845012345', 'except' => $this->customer->getRouteKey()])->assertJsonCount(1, 'items')->assertJsonPath('items.0.kind', 'Lead');
        $lookup(['kind' => 'lead', 'phone' => '9845012345', 'except' => $lead->getRouteKey()])->assertJsonCount(1, 'items')->assertJsonPath('items.0.kind', 'Customer');
        $lookup(['kind' => 'supplier', 'name' => 'Blue Cabs', 'phone' => '9000000001', 'except' => $supplier->getRouteKey()])->assertJsonCount(0, 'items');

        // A converted lead and its own customer share a number on purpose.
        $lead->forceFill(['customer_id' => $this->customer->id])->save();
        $lookup(['kind' => 'lead', 'phone' => '9845012345', 'except' => $lead->getRouteKey()])->assertJsonCount(0, 'items');
    }

    public function test_trip_page_says_the_booking_is_not_changed(): void
    {
        $trip = $this->record('trip', true);
        $this->get(route('trips.edit', $trip))->assertOk()->assertDontSee('This changes the trip only');

        $booking = Booking::factory()->create([...$this->own, 'customer_id' => $this->customer->id, 'trip_id' => $trip->id, 'status' => BookingStatus::Confirmed]);
        $this->get(route('trips.edit', $trip))->assertOk()->assertSee(['This changes the trip only', "Booking #{$booking->number}"]);
    }
}
