<?php

namespace Tests\Feature;

use App\Enums\LeadSource;
use App\Enums\LeadStatus;
use App\Models\Booking;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Enquiry;
use App\Models\FollowUp;
use App\Models\Lead;
use App\Models\Trip;
use App\Models\User;
use App\Services\DashboardOperationsService;
use App\Services\OwnershipService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** Who looks after each record, and handing work over. */
class OwnershipTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private User $asha;

    private User $ravi;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        $this->company = Company::factory()->create();
        $this->asha = $this->staff('Asha');
        $this->ravi = $this->staff('Ravi');
        $this->actingAs($this->asha);
    }

    private function staff(string $name, string $role = 'company_user', ?Company $company = null): User
    {
        $user = User::factory()->create(['name' => $name, 'company_id' => ($company ?? $this->company)->id]);
        $user->assignRole($role);

        return $user;
    }

    private function give(string $type, Model $record, ?User $to): TestResponse
    {
        return $this->patch(route('owners.update', ['type' => $type, 'key' => $record->getRouteKey()]), ['owner_id' => $to?->id]);
    }

    /** A lead taken all the way to a booking through the real forms. */
    private function journey(User $owner): array
    {
        $lead = Lead::factory()->create(['company_id' => $this->company->id, 'destination' => 'Goa', 'owner_id' => $owner->id]);
        $this->post(route('leads.convert', $lead))->assertSessionHasNoErrors();
        $enquiry = Enquiry::firstOrFail();
        $this->post(route('trips.store'), ['customer_id' => $enquiry->customer_id, 'enquiry_id' => $enquiry->id, 'destination' => 'Goa'])->assertSessionHasNoErrors();
        $trip = Trip::firstOrFail();
        $this->post(route('bookings.store'), ['customer_id' => $trip->customer_id, 'trip_id' => $trip->id])->assertSessionHasNoErrors();

        return [$lead, $enquiry, $trip, Booking::firstOrFail(), Customer::firstOrFail()];
    }

    public function test_whoever_adds_a_lead_looks_after_it_unless_they_choose_someone(): void
    {
        $data = ['name' => 'Meera', 'phone' => '9845012345', 'source' => LeadSource::cases()[0]->value];

        $this->post(route('leads.store'), $data)->assertSessionHasNoErrors();
        $this->assertSame($this->asha->id, Lead::latest('id')->first()->owner_id);

        $this->post(route('leads.store'), [...$data, 'owner_id' => $this->ravi->id])->assertSessionHasNoErrors();
        $this->assertSame($this->ravi->id, Lead::latest('id')->first()->owner_id);

        $this->post(route('leads.store'), [...$data, 'owner_id' => ''])->assertSessionHasNoErrors();
        $this->assertNull(Lead::latest('id')->first()->owner_id);

        $stranger = $this->staff('Stranger', company: Company::factory()->create());
        $this->post(route('leads.store'), [...$data, 'owner_id' => $stranger->id])->assertSessionHasErrors('owner_id');
    }

    public function test_the_owner_follows_from_lead_to_booking(): void
    {
        foreach ($this->journey($this->ravi) as $record) {
            $this->assertSame($this->ravi->id, $record->refresh()->owner_id, $record::class);
        }
    }

    public function test_new_work_never_lands_on_someone_who_left(): void
    {
        $this->ravi->update(['is_active' => false]);

        [, $enquiry, $trip] = $this->journey($this->ravi);

        $this->assertSame([$this->asha->id, $this->asha->id], [$enquiry->owner_id, $trip->owner_id]);
    }

    public function test_handing_over_moves_later_records_held_by_the_same_person(): void
    {
        [$lead, $enquiry, $trip, $booking] = $this->journey($this->ravi);
        $third = $this->staff('Third');
        $booking->forceFill(['owner_id' => $third->id])->save();

        $this->give('lead', $lead, $this->asha)->assertSessionHas('status', 'Asha now looks after this, including 1 enquiry and 1 trip.');

        $this->assertSame($this->asha->id, $lead->refresh()->owner_id);
        $this->assertSame($this->asha->id, $enquiry->refresh()->owner_id);
        $this->assertSame($this->asha->id, $trip->refresh()->owner_id);
        $this->assertSame($third->id, $booking->refresh()->owner_id);
        $this->assertDatabaseHas('activity_log', ['subject_type' => Trip::class, 'description' => 'Asha now looks after this.']);
    }

    public function test_only_active_colleagues_can_be_given_work(): void
    {
        $lead = Lead::factory()->create(['company_id' => $this->company->id]);
        $other = Company::factory()->create();

        $this->give('lead', $lead, $this->staff('Stranger', company: $other))->assertSessionHasErrors('owner_id');
        $this->ravi->update(['is_active' => false]);
        $this->give('lead', $lead, $this->ravi)->assertSessionHasErrors('owner_id');
        $this->give('lead', $lead, null)->assertSessionHasNoErrors();
        $this->assertNull($lead->refresh()->owner_id);

        $theirs = Lead::factory()->create(['company_id' => $other->id]);
        $this->give('lead', $theirs, $this->asha)->assertNotFound();
    }

    public function test_every_page_shows_and_filters_by_owner(): void
    {
        $records = $this->journey($this->ravi);

        foreach (['leads' => 0, 'enquiries' => 1, 'trips' => 2, 'bookings' => 3, 'customers' => 4] as $page => $index) {
            $this->followingRedirects()->get(route("{$page}.show", $records[$index]))->assertOk()->assertSee(['Looked after by', 'Ravi', 'Hand over']);
            $this->followingRedirects()->get(route("{$page}.index", ['owner' => $this->ravi->getRouteKey()]))->assertOk()->assertDontSee('Nothing matches this view');
            $this->followingRedirects()->get(route("{$page}.index", ['owner' => 'me']))->assertOk()->assertSee('Nothing matches this view');
            $this->followingRedirects()->get(route("{$page}.index", ['owner' => 'none']))->assertOk()->assertSee('Nothing matches this view');
        }
    }

    public function test_a_company_of_one_sees_no_owner_controls(): void
    {
        $this->ravi->delete();
        $lead = Lead::factory()->create(['company_id' => $this->company->id]);

        $this->get(route('leads.index'))->assertOk()->assertDontSee('Looked after by');
        $this->get(route('leads.show', $lead))->assertOk()->assertDontSee('Looked after by');
        $this->get(route('leads.create'))->assertOk()->assertDontSee('Looked after by');
        $this->get(route('dashboard'))->assertOk()->assertDontSee('Only mine');
    }

    public function test_follow_ups_belong_to_whoever_looks_after_the_record(): void
    {
        $lead = Lead::factory()->create(['company_id' => $this->company->id, 'owner_id' => $this->ravi->id]);
        $lead->followUps()->create(['due_at' => now()->subDay(), 'reason' => 'Confirm hotel choice']);

        $this->get(route('follow-ups.index', ['owner' => 'me']))->assertOk()->assertDontSee('Confirm hotel choice');
        $this->give('lead', $lead, $this->asha);
        $this->get(route('follow-ups.index', ['owner' => 'me']))->assertOk()->assertSee('Confirm hotel choice');
        $this->assertSame(1, FollowUp::query()->ownedBy('me')->count());
    }

    public function test_the_dashboard_can_show_only_my_work_and_remembers_it(): void
    {
        foreach ([$this->asha, $this->ravi] as $owner) {
            Lead::factory()->create(['company_id' => $this->company->id, 'name' => "Lead of {$owner->name}", 'owner_id' => $owner->id])
                ->followUps()->create(['due_at' => now()->subDay()]);
        }

        $this->assertSame(2, app(DashboardOperationsService::class)->actionDesk()['total']);
        $this->assertSame(1, app(DashboardOperationsService::class)->actionDesk($this->asha->id)['total']);

        $this->get(route('dashboard'))->assertSee('Needs action (2)');
        $this->get(route('dashboard', ['desk' => 'mine']))->assertSee('Needs action (1)')->assertDontSee('Follow up · Lead: Lead of Ravi');
        $this->get(route('dashboard'))->assertSee('Needs action (1)');
        $this->get(route('dashboard', ['desk' => 'everyone']))->assertSee('Needs action (2)');
    }

    public function test_an_admin_hands_over_everything_open_when_someone_leaves(): void
    {
        $own = ['company_id' => $this->company->id, 'owner_id' => $this->ravi->id];
        $open = Lead::factory()->create($own);
        $lost = Lead::factory()->create([...$own, 'status' => LeadStatus::Lost]);
        $lostButPlanned = Lead::factory()->create([...$own, 'status' => LeadStatus::Lost]);
        $lostButPlanned->followUps()->create(['due_at' => now()->addMonth()]);
        $admin = $this->staff('Admin', 'company_admin');
        $this->actingAs($admin);

        $this->patch(route('admin.users.toggle-active', $this->ravi))->assertRedirect(route('admin.users.hand-over', $this->ravi));
        $this->get(route('admin.users.hand-over', $this->ravi))->assertOk()->assertSee('Who takes over?');
        $this->post(route('admin.users.hand-over.store', $this->ravi), ['to' => $this->ravi->id])->assertSessionHasErrors('to');
        $this->post(route('admin.users.hand-over.store', $this->ravi), ['to' => $this->asha->id])
            ->assertSessionHas('status', 'Asha now looks after 2 leads.');

        $this->assertSame($this->asha->id, $open->refresh()->owner_id);
        $this->assertSame($this->asha->id, $lostButPlanned->refresh()->owner_id);
        $this->assertSame($this->ravi->id, $lost->refresh()->owner_id);
        $this->assertSame([], app(OwnershipService::class)->openWork($this->ravi));
    }

    public function test_ordinary_staff_and_other_companies_cannot_hand_over_a_colleagues_work(): void
    {
        $this->get(route('admin.users.hand-over', $this->ravi))->assertForbidden();

        $this->actingAs($this->staff('Other admin', 'company_admin', Company::factory()->create()));
        $this->post(route('admin.users.hand-over.store', $this->ravi), ['to' => $this->asha->id])->assertNotFound();
    }
}
