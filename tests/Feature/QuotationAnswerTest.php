<?php

namespace Tests\Feature;

use App\Enums\QuotationVersionStatus as Stage;
use App\Enums\TripStatus;
use App\Models\Booking;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Quotation;
use App\Models\QuotationLineItem;
use App\Models\QuotationVersion;
use App\Models\Trip;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

/** The customer accepts a quotation, or asks for a change, on their own link. */
class QuotationAnswerTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        $this->company = Company::factory()->create(['name' => 'Blue Sail Travels', 'phone' => '9000011111']);
        $this->user = $this->staff($this->company);
    }

    private function staff(Company $company): User
    {
        $user = User::factory()->create(['company_id' => $company->id]);
        $user->assignRole('company_user');

        return $user;
    }

    private function sent(array $attributes = [], ?Quotation $quotation = null): QuotationVersion
    {
        $own = ['company_id' => $this->company->id];

        if (! $quotation) {
            $customer = Customer::factory()->create([...$own, 'name' => 'Meera']);
            $trip = Trip::factory()->create([...$own, 'customer_id' => $customer->id, 'destination' => 'Munnar', 'status' => TripStatus::Planning]);
            $quotation = Quotation::factory()->create([...$own, 'trip_id' => $trip->id]);
        }

        $version = QuotationVersion::factory()->create([...$own, 'quotation_id' => $quotation->id, 'status' => Stage::Sent, 'sent_at' => now(), 'valid_until' => null, ...$attributes]);
        $version->forceFill(['share_token' => Str::random(40)])->save();
        QuotationLineItem::factory()->create([...$own, 'quotation_version_id' => $version->id, 'sell_price' => 12500]);

        return $version;
    }

    private function accept(QuotationVersion $version): TestResponse
    {
        return $this->post(route('quotations.public.accept', $version->share_token));
    }

    private function ask(QuotationVersion $version, ?string $text = 'One more night please'): TestResponse
    {
        return $this->post(route('quotations.public.change', $version->share_token), ['change_request' => $text]);
    }

    private function page(QuotationVersion $version): TestResponse
    {
        return $this->get(route('quotations.public', $version->share_token))->assertOk();
    }

    /** Read past the company scope, whoever is signed in. */
    private function fresh(QuotationVersion $version): QuotationVersion
    {
        return QuotationVersion::withoutGlobalScopes()->findOrFail($version->id);
    }

    public function test_the_customer_accepts_without_a_login(): void
    {
        $version = $this->sent();
        $this->page($version)->assertSee(['Yes, I accept', 'Ask for a change', '12,500.00']);

        $this->accept($version)->assertRedirect(route('quotations.public', $version->share_token).'#answer');

        $this->assertSame(Stage::Accepted, $this->fresh($version)->status);
        $this->assertNotNull($this->fresh($version)->customer_accepted_at);
        $this->page($version)->assertSee('You have accepted this quotation')->assertDontSee('Yes, I accept');

        $log = Activity::query()->where('description', 'Quotation V1 accepted online.')->get();
        $this->assertCount(2, $log);
        $this->assertSame(['Meera'], $log->pluck('causer.name')->unique()->all());
    }

    public function test_accepting_twice_changes_nothing_more(): void
    {
        $version = $this->sent();
        $this->accept($version);
        $logged = Activity::query()->count();

        $this->accept($version)->assertRedirect();
        $this->ask($version)->assertSessionHas('unsent', 'One more night please');

        $this->assertSame($logged, Activity::query()->count());
        $this->assertNull($this->fresh($version)->change_request);
        $this->page($version);
    }

    public function test_asking_for_a_change_keeps_the_offer_open_and_tells_staff(): void
    {
        $version = $this->sent();

        $this->ask($version, "Cheaper hotel <b>please</b>\nand one more night")->assertRedirect();

        $this->assertSame(Stage::Sent, $this->fresh($version)->status);
        $this->page($version)->assertSee(['Your change was sent to Blue Sail Travels', 'Accept as it is'])->assertDontSee('<b>please</b>', false);

        $this->actingAs($this->user);
        $this->get(route('quotation-versions.show', $version))->assertOk()
            ->assertSee(['They asked for a change', 'Change asked for', 'Cheaper hotel', 'Make a new version', 'They said yes']);
        $this->get(route('trips.show', $version->quotation->trip))->assertOk()->assertSee('They asked for a change');
    }

    public function test_the_draft_that_answers_a_change_shows_what_was_asked(): void
    {
        $version = $this->sent();
        $this->ask($version, 'Cheaper hotel');

        $this->actingAs($this->user)->post(route('quotation-versions.new-version', $version));
        $draft = QuotationVersion::query()->where('version_number', 2)->sole();

        $this->assertNull($draft->change_request);
        $this->get(route('quotation-versions.show', $draft))->assertOk()->assertSee(['Change asked for on V1', 'Cheaper hotel']);
        $this->get(route('quotation-versions.show', $version))->assertOk()->assertSee('Open draft V2');
    }

    public function test_an_empty_or_too_long_change_is_refused_on_the_same_page(): void
    {
        $version = $this->sent();
        $back = route('quotations.public', $version->share_token).'#answer';

        $this->ask($version, '  ')->assertRedirect($back)->assertSessionHasErrors('change_request');
        $this->ask($version, str_repeat('a', 1001))->assertRedirect($back)->assertSessionHasErrors('change_request');
        $this->assertNull($this->fresh($version)->change_requested_at);
    }

    public function test_an_offer_that_ended_cannot_be_answered(): void
    {
        $expired = $this->sent(['valid_until' => now()->subDay()]);
        $rejected = $this->sent(['status' => Stage::Rejected]);
        $cancelled = $this->sent();
        $cancelled->quotation->trip->update(['status' => TripStatus::Cancelled]);
        $replaced = $this->sent();
        $this->sent(['version_number' => 2], $replaced->quotation);

        foreach ([$expired, $rejected, $cancelled, $replaced] as $version) {
            $before = $version->refresh()->status;
            $this->page($version)->assertDontSee('Yes, I accept');
            $this->accept($version)->assertRedirect();
            $this->ask($version)->assertRedirect();

            $this->assertSame($before, $this->fresh($version)->status);
            $this->assertNull($this->fresh($version)->change_requested_at);
        }

        $this->page($replaced)->assertSee('replaced by a newer one');
        $this->page($cancelled)->assertSee('no longer open');
    }

    public function test_an_unsent_draft_does_not_close_the_offer(): void
    {
        $version = $this->sent();
        $this->sent(['version_number' => 2, 'status' => Stage::Draft], $version->quotation);

        $this->accept($version);

        $this->assertSame(Stage::Accepted, $this->fresh($version)->status);
    }

    public function test_links_that_are_off_unsent_or_of_an_inactive_company_cannot_be_answered(): void
    {
        $draft = $this->sent(['status' => Stage::Draft]);
        $this->accept($draft)->assertNotFound();
        $this->ask($draft)->assertNotFound();
        $this->post('/q/'.str_repeat('a', 40).'/accept')->assertNotFound();

        $version = $this->sent();
        $this->company->forceFill(['is_active' => false])->save();
        $this->accept($version)->assertNotFound();
        $this->assertSame(Stage::Sent, $this->fresh($version)->status);
    }

    public function test_staff_of_the_company_cannot_answer_for_the_customer(): void
    {
        $version = $this->sent();
        $this->actingAs($this->user);

        $this->page($version)->assertSee('You are signed in as staff')->assertDontSee('Yes, I accept');
        $this->accept($version)->assertForbidden();
        $this->ask($version)->assertForbidden();
        $this->assertSame(Stage::Sent, $this->fresh($version)->status);
    }

    public function test_accepting_a_revision_replaces_the_first_one_even_when_signed_in_elsewhere(): void
    {
        $first = $this->sent(['status' => Stage::Accepted]);
        $second = $this->sent(['version_number' => 2], $first->quotation);

        $this->actingAs($this->staff(Company::factory()->create()));
        $this->accept($second)->assertRedirect();

        $this->assertSame(Stage::Superseded, $this->fresh($first)->status);
        $this->assertSame(Stage::Accepted, $this->fresh($second)->status);
        $this->assertSame(0, Activity::query()->where('causer_type', User::class)->count());
    }

    public function test_the_dashboard_lists_answers_until_staff_act(): void
    {
        $accepted = $this->sent();
        $this->accept($accepted);
        $change = $this->sent();
        $this->ask($change);
        $byStaff = $this->sent(['status' => Stage::Accepted]);

        $this->actingAs($this->user);
        $desk = fn () => $this->get(route('dashboard'))->assertOk()->viewData('actionDesk')['categories']['answer'];

        $this->assertSame(2, $desk()['count']);
        $this->get(route('dashboard'))->assertSee(['Meera accepted, create the booking', 'Meera wants a change', 'accepted online']);
        $this->get(route('activity.index'))->assertOk()->assertSee('accepted online');
        $listed = $this->get(route('trips.index', ['readiness' => 'customer_answered']))->assertOk()->viewData('trips');
        $this->assertEqualsCanonicalizing([$accepted->quotation->trip_id, $change->quotation->trip_id], $listed->modelKeys());
        $this->assertNotContains($byStaff->quotation->trip_id, $listed->modelKeys());

        Booking::factory()->create(['company_id' => $this->company->id, 'trip_id' => $accepted->quotation->trip_id, 'customer_id' => $accepted->quotation->trip->customer_id]);
        $this->assertSame(1, $desk()['count']);

        $this->post(route('quotation-versions.new-version', $change));
        $this->assertSame(0, $desk()['count']);
    }

    public function test_dashboard_answers_count_past_the_cap_and_stay_inside_the_company(): void
    {
        foreach (range(1, 7) as $i) {
            $this->ask($this->sent());
            $this->travel(2)->minutes();
        }

        $desk = fn (User $user) => $this->actingAs($user)->get(route('dashboard'))->assertOk();
        $answers = $desk($this->user)->assertSee('+2 more answers')->viewData('actionDesk')['categories']['answer'];
        $this->assertSame(7, $answers['count']);
        $this->assertCount(5, $answers['rows']);

        $other = $desk($this->staff(Company::factory()->create()))->assertDontSee('asked for online');
        $this->assertSame(0, $other->viewData('actionDesk')['categories']['answer']['count']);
    }

    public function test_opening_the_page_often_does_not_use_up_the_answer_limit(): void
    {
        $version = $this->sent();
        foreach (range(1, 12) as $i) {
            $this->page($version);
        }

        $this->accept($version)->assertRedirect();
        foreach (range(1, 9) as $i) {
            $this->accept($version);
        }
        $this->accept($version)->assertTooManyRequests();
    }
}
