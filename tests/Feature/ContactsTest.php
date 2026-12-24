<?php

namespace Tests\Feature;

use App\Enums\BookingItemStatus;
use App\Enums\BookingStatus;
use App\Enums\CommissionStatus;
use App\Enums\ContactCategory;
use App\Enums\EnquiryStatus;
use App\Enums\LeadSource;
use App\Enums\ReferralType;
use App\Models\Booking;
use App\Models\BookingItem;
use App\Models\Company;
use App\Models\Contact;
use App\Models\ContactInteraction;
use App\Models\Customer;
use App\Models\CustomerPayment;
use App\Models\CustomerRefund;
use App\Models\Enquiry;
use App\Models\FollowUp;
use App\Models\Lead;
use App\Models\ReferralCommission;
use App\Models\Supplier;
use App\Models\Trip;
use App\Models\User;
use App\Services\ContactInsightsService;
use App\Services\ReferralStatsService;
use App\Services\ReferrerService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

/** Contacts, referral credit, the figures built on it, and commission. */
class ContactsTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(now()->setDate(2026, 12, 15)->setTime(10, 0));
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->company = Company::factory()->create(['name' => 'Blue Sail Travels']);
        $this->user = $this->staff($this->company);
        $this->actingAs($this->user);
    }

    private function staff(Company $company, string $role = 'company_user'): User
    {
        $user = User::factory()->create(['company_id' => $company->id]);
        $user->assignRole($role);

        return $user;
    }

    private function contact(array $attributes = []): Contact
    {
        return Contact::factory()->create(['company_id' => $this->company->id, ...$attributes]);
    }

    private function customer(array $attributes = []): Customer
    {
        return Customer::factory()->create(['company_id' => $this->company->id, ...$attributes]);
    }

    /** A referred enquiry, optionally with a trip and bookings. Each booking is [price, status]. */
    private function referral(Contact $contact, array $bookings = [], array $attributes = []): Enquiry
    {
        $customer = $this->customer();
        $enquiry = Enquiry::factory()->create([
            'company_id' => $this->company->id, 'customer_id' => $customer->id, 'destination' => 'Goa',
            'referred_by_contact_id' => $contact->id, 'referral_type' => ReferralType::Partner, ...$attributes,
        ]);

        if ($bookings) {
            $trip = Trip::factory()->create(['company_id' => $this->company->id, 'customer_id' => $customer->id, 'enquiry_id' => $enquiry->id, 'destination' => $enquiry->destination]);
            foreach ($bookings as [$price, $status]) {
                $booking = Booking::factory()->create(['company_id' => $this->company->id, 'customer_id' => $customer->id, 'trip_id' => $trip->id, 'status' => $status]);
                BookingItem::factory()->create(['company_id' => $this->company->id, 'booking_id' => $booking->id, 'sell_price' => $price, 'cost' => 0, 'status' => BookingItemStatus::Confirmed]);
            }
        }

        return $enquiry;
    }

    // ---------------------------------------------------------------- Contacts

    public function test_staff_add_a_contact_with_tags_and_open_it(): void
    {
        $this->post(route('contacts.store'), [
            'name' => 'Ravi Menon', 'organisation' => 'Menon Holidays', 'category' => 'agent', 'phone' => '98450 11122',
            'city' => 'Kochi', 'tags' => 'Weddings, goa ,weddings', 'commission_terms' => '5% of the package',
        ])->assertRedirect();

        $contact = Contact::query()->sole();
        $this->assertSame(['weddings', 'goa'], $contact->tags);
        $this->assertSame(ContactCategory::Agent, $contact->category);
        $this->assertSame($this->user->id, $contact->owner_id);

        $this->get(route('contacts.show', $contact))->assertOk()
            ->assertSee(['Ravi Menon', 'Menon Holidays', 'Travel agent', '5% of the package', 'Time to reconnect']);
        $this->get(route('contacts.index', ['tag' => 'goa']))->assertOk()->assertSee('Ravi Menon');
        $this->get(route('contacts.index', ['tag' => 'cruise']))->assertOk()->assertDontSee('Ravi Menon');
    }

    public function test_every_contacts_page_has_a_compact_empty_state(): void
    {
        $this->get(route('contacts.overview'))->assertOk()->assertSee(['Add the people who send you work', 'Add contact']);
        $this->get(route('contacts.index'))->assertOk()->assertSee('No contacts yet');
        $this->get(route('contacts.referrals'))->assertOk()->assertSee('No referred enquiries');

        $contact = $this->contact(['name' => 'Ravi']);
        $this->get(route('contacts.overview'))->assertOk()->assertSee(['No referrals', 'Nothing waiting']);
        $this->get(route('contacts.show', $contact))->assertOk()->assertSee(['No enquiry credited to them yet', 'Nothing yet.', 'Nothing planned.']);
        $this->get(route('contacts.index', ['q' => 'nobody']))->assertOk()->assertSee('Nothing matches this view');
    }

    public function test_a_customer_or_supplier_is_linked_once_never_copied(): void
    {
        $customer = $this->customer(['name' => 'Asha Nair', 'phone' => '9811122233']);
        $supplier = Supplier::factory()->create(['company_id' => $this->company->id, 'name' => 'Lake Hotel']);

        $this->post(route('contacts.from-customer', $customer))->assertRedirect();
        $this->post(route('contacts.from-customer', $customer))->assertSessionHas('status', 'Asha Nair is already in Contacts.');
        $this->post(route('contacts.from-supplier', $supplier))->assertRedirect();
        $this->post(route('contacts.from-supplier', $supplier))->assertRedirect();

        $this->assertSame(2, Contact::query()->count());
        $this->assertSame(1, Customer::query()->count());
        $this->assertSame(1, Supplier::query()->count());
        $this->assertSame(ContactCategory::PastCustomer, $customer->contact->category);
        $this->assertSame(ContactCategory::Hotel, $supplier->contact->category);

        // Linking by hand to a customer already in Contacts points at that contact.
        $this->post(route('contacts.store'), ['name' => 'Asha again', 'category' => 'personal', 'customer_id' => $customer->id])
            ->assertSessionHasErrors(['customer_id' => 'This customer is already in Contacts as Asha Nair. Open that contact instead.']);

        $this->get(route('customers.show', $customer))->assertSee('Open in Contacts');
        $this->get(route('suppliers.show', $supplier))->assertSee('Open in Contacts');
    }

    public function test_the_database_refuses_a_second_contact_for_one_customer(): void
    {
        $customer = $this->customer();
        $this->contact(['customer_id' => $customer->id]);

        $this->expectException(UniqueConstraintViolationException::class);
        $this->contact(['customer_id' => $customer->id]);
    }

    public function test_the_same_customer_may_have_a_contact_in_each_company(): void
    {
        $other = Company::factory()->create();
        $customer = $this->customer();
        $this->contact(['customer_id' => $customer->id]);
        Contact::factory()->create(['company_id' => $other->id, 'customer_id' => $customer->id]);

        $this->assertSame(2, Contact::query()->withoutGlobalScopes()->where('customer_id', $customer->id)->count());
    }

    public function test_logging_a_conversation_moves_last_contacted_and_can_set_a_follow_up(): void
    {
        $contact = $this->contact(['name' => 'Ravi', 'last_contacted_at' => now()->subDays(90)]);
        $this->assertTrue($contact->isQuiet());

        $this->post(route('contact-interactions.store', $contact), [
            'kind' => 'meeting', 'summary' => 'Met at the travel fair. Will send two families.',
            'happened_at' => now()->subHour()->format('Y-m-d\TH:i'), 'follow_up_on' => now()->addWeek()->format('Y-m-d'),
        ])->assertRedirect();

        $contact->refresh();
        $this->assertFalse($contact->isQuiet());
        $this->assertTrue($contact->last_contacted_at->eq(now()->subHour()->startOfMinute()));
        $followUp = FollowUp::query()->sole();
        $this->assertSame(Contact::class, $followUp->followupable_type);
        $this->assertSame('10:00', $followUp->due_at->format('H:i'));

        // An older call does not hide the newer one.
        $this->post(route('contact-interactions.store', $contact), ['kind' => 'call', 'summary' => 'Old call', 'happened_at' => now()->subMonth()->format('Y-m-d\TH:i')]);
        $this->assertTrue($contact->fresh()->last_contacted_at->eq(now()->subHour()->startOfMinute()));

        // Removing the newest one moves it back.
        $this->delete(route('contact-interactions.destroy', ContactInteraction::query()->where('kind', 'meeting')->sole()))->assertRedirect();
        $this->assertTrue($contact->fresh()->last_contacted_at->eq(now()->subMonth()->startOfMinute()));

        $this->post(route('contact-interactions.store', $contact), ['kind' => 'call', 'summary' => 'x', 'happened_at' => now()->addDay()->format('Y-m-d\TH:i')])
            ->assertSessionHasErrors('happened_at');
        $this->get(route('contacts.show', $contact))->assertSee(['Old call', 'Called']);
    }

    // ---------------------------------------------------------------- Follow-ups

    public function test_contact_follow_ups_use_the_existing_follow_up_list(): void
    {
        $contact = $this->contact(['name' => 'Ravi Menon']);
        $this->post(route('follow-ups.store'), [
            'subject_type' => 'contact', 'subject_id' => $contact->id, 'due_at' => now()->subHour()->format('Y-m-d\TH:i'), 'reason' => 'Ask about March group',
        ])->assertRedirect();

        $this->get(route('follow-ups.index'))->assertOk()->assertSee(['Contact', 'Ravi Menon', 'Ask about March group']);
        $this->get(route('follow-ups.index', ['q' => 'Ravi']))->assertOk()->assertSee('Ask about March group');
        $this->get(route('dashboard'))->assertOk()->assertSee('Follow up · Contact: Ravi Menon');
        $this->get(route('contacts.show', $contact))->assertSee(['Late: Ask about March group', 'Mark done']);
        $this->get(route('contacts.overview'))->assertSee(['Do next', 'Late', 'Ravi Menon']);

        $this->patch(route('follow-ups.complete', FollowUp::query()->sole()))->assertRedirect();
        $this->get(route('contacts.show', $contact))->assertSee('Follow-up done');
    }

    public function test_another_companys_contact_cannot_get_a_follow_up(): void
    {
        $theirs = Contact::factory()->create(['company_id' => Company::factory()->create()->id]);

        $this->post(route('follow-ups.store'), ['subject_type' => 'contact', 'subject_id' => $theirs->id, 'due_at' => now()->addDay()->format('Y-m-d\TH:i')])->assertNotFound();
        $this->assertSame(0, FollowUp::query()->withoutGlobalScopes()->count());
    }

    public function test_handing_over_work_moves_active_contacts_only(): void
    {
        $admin = $this->staff($this->company, 'company_admin');
        $leaver = $this->staff($this->company);
        $this->contact(['owner_id' => $leaver->id]);
        $this->contact(['owner_id' => $leaver->id, 'is_active' => false]);

        $this->actingAs($admin)->post(route('admin.users.hand-over.store', $leaver), ['to' => $admin->id]);

        $this->assertSame(1, Contact::query()->where('owner_id', $admin->id)->count());
    }

    // ---------------------------------------------------------------- Referral credit

    public function test_an_enquiry_credits_a_saved_contact_and_works_out_type_and_source(): void
    {
        $agent = $this->contact(['name' => 'Ravi', 'category' => ContactCategory::Agent]);
        $customer = $this->customer();

        $this->post(route('enquiries.store'), [
            'customer_id' => $customer->id, 'destination' => 'Munnar', 'referrer' => 'contact:'.$agent->id,
            'campaign' => 'Diwali offer', 'referral_notes' => 'Two families',
        ])->assertSessionHasNoErrors()->assertRedirect();

        $enquiry = Enquiry::query()->sole();
        $this->assertSame($agent->id, $enquiry->referred_by_contact_id);
        $this->assertSame(ReferralType::Agent, $enquiry->referral_type);
        $this->assertSame(LeadSource::Referral, $enquiry->source);
        $this->assertSame('Diwali offer', $enquiry->campaign);

        $this->get(route('enquiries.show', $enquiry))->assertSee(['Referred by', 'Ravi', 'Agent referral', 'Diwali offer', 'Record commission']);
        $this->get(route('contacts.show', $agent))->assertSee(['Referred', $customer->name, 'Munnar']);
    }

    public function test_picking_a_customer_as_referrer_makes_their_contact_once(): void
    {
        $asha = $this->customer(['name' => 'Asha Nair']);
        $first = $this->customer();
        $second = $this->customer();

        foreach ([$first, $second] as $customer) {
            $this->post(route('enquiries.store'), ['customer_id' => $customer->id, 'destination' => 'Ooty', 'referrer' => 'customer:'.$asha->id])
                ->assertSessionHasNoErrors();
        }

        $contact = Contact::query()->sole();
        $this->assertSame($asha->id, $contact->customer_id);
        $this->assertSame(ContactCategory::PastCustomer, $contact->category);
        $this->assertSame(3, Customer::query()->count());
        $this->assertSame([ReferralType::Customer, ReferralType::Customer], Enquiry::query()->pluck('referral_type')->all());
        $this->assertSame(LeadSource::ExistingCustomer, Enquiry::query()->first()->source);

        // Racing saves: the unique index decides, and the loser reuses the winner's contact.
        $again = app(ReferrerService::class)->forCustomer($asha);
        $this->assertTrue($again->is($contact));
    }

    public function test_a_customer_cannot_refer_their_own_enquiry(): void
    {
        $asha = $this->customer(['phone' => '9811122233']);

        $this->post(route('enquiries.store'), ['customer_id' => $asha->id, 'destination' => 'Ooty', 'referrer' => 'customer:'.$asha->id])
            ->assertSessionHasErrors(['referrer' => 'A customer cannot refer their own enquiry.']);
        $this->post(route('enquiries.store'), ['customer_id' => $asha->id, 'destination' => 'Ooty', 'new_referrer_name' => 'Asha', 'new_referrer_phone' => '+91 98111 22233'])
            ->assertSessionHasErrors('new_referrer_phone');
        $this->assertSame(0, Enquiry::query()->count());
        $this->assertSame(0, Contact::query()->count());
    }

    public function test_a_new_referrer_typed_on_the_enquiry_reuses_a_matching_number(): void
    {
        $ravi = $this->contact(['name' => 'Ravi', 'phone' => '9845011122']);
        $customer = $this->customer();

        $this->post(route('enquiries.store'), ['customer_id' => $customer->id, 'destination' => 'Goa', 'new_referrer_name' => 'Ravi M', 'new_referrer_phone' => '+91 98450 11122'])
            ->assertSessionHasNoErrors();
        $this->post(route('enquiries.store'), ['customer_id' => $customer->id, 'destination' => 'Goa', 'new_referrer_name' => 'Meera', 'new_referrer_phone' => '9000000001', 'new_referrer_category' => 'corporate'])
            ->assertSessionHasNoErrors();

        $this->assertSame(2, Contact::query()->count());
        $this->assertSame([$ravi->id, Contact::query()->where('name', 'Meera')->value('id')], Enquiry::query()->orderBy('id')->pluck('referred_by_contact_id')->all());
        $this->assertSame(ContactCategory::Corporate, Contact::query()->where('name', 'Meera')->value('category'));
    }

    public function test_inactive_contacts_keep_their_credit_but_cannot_be_picked_again(): void
    {
        $ravi = $this->contact(['name' => 'Ravi Inactive', 'phone' => '9845011122']);
        $enquiry = $this->referral($ravi, [[5000, BookingStatus::Confirmed]]);

        $this->patch(route('contacts.toggle-active', $ravi))->assertSessionHas('status', 'Ravi Inactive is now inactive. Their past referrals still count.');
        $this->assertFalse($ravi->fresh()->is_active);

        $customer = $this->customer();
        $this->post(route('enquiries.store'), ['customer_id' => $customer->id, 'destination' => 'Goa', 'referrer' => 'contact:'.$ravi->id])
            ->assertSessionHasErrors(['referrer' => 'Ravi Inactive is marked inactive. Reactivate them in Contacts to record new referrals.']);
        $this->post(route('enquiries.store'), ['customer_id' => $customer->id, 'destination' => 'Goa', 'new_referrer_name' => 'R', 'new_referrer_phone' => '9845011122'])
            ->assertSessionHasErrors('new_referrer_phone');

        // Saving the old enquiry with its referrer unchanged is fine.
        $this->put(route('enquiries.update', $enquiry), [
            'destination' => 'Goa', 'status' => $enquiry->status->value, 'referral_shown' => 1, 'referrer' => 'contact:'.$ravi->id,
        ])->assertSessionHasNoErrors();
        $this->assertSame($ravi->id, $enquiry->fresh()->referred_by_contact_id);

        $this->getJson(route('contacts.lookup'))->assertJsonMissing(['title' => 'Ravi Inactive']);
        $figures = app(ReferralStatsService::class)->byContact(null, [$ravi->id])->get($ravi->id);
        $this->assertSame(1, $figures->won);
        $this->get(route('contacts.referrals'))->assertSee(['Ravi Inactive', 'inactive']);
        $this->get(route('contacts.index', ['view' => 'inactive']))->assertSee('Ravi Inactive');
        $this->get(route('contacts.index'))->assertDontSee('Ravi Inactive');
    }

    public function test_editing_an_enquiry_without_the_referral_section_leaves_it_alone(): void
    {
        $ravi = $this->contact();
        $enquiry = $this->referral($ravi, [], ['campaign' => 'Fair']);

        $this->put(route('enquiries.update', $enquiry), ['destination' => 'Kerala', 'status' => 'planning'])->assertSessionHasNoErrors();
        $this->assertSame($ravi->id, $enquiry->fresh()->referred_by_contact_id);
        $this->assertSame('Fair', $enquiry->fresh()->campaign);

        $this->put(route('enquiries.update', $enquiry), ['destination' => 'Kerala', 'status' => 'planning', 'referral_shown' => 1, 'referrer' => ''])->assertSessionHasNoErrors();
        $this->assertNull($enquiry->fresh()->referred_by_contact_id);
        $this->assertNull($enquiry->fresh()->referral_type);
    }

    public function test_lead_attribution_carries_into_the_enquiry_on_conversion(): void
    {
        $ravi = $this->contact(['name' => 'Ravi', 'category' => ContactCategory::Hotel]);

        $this->post(route('leads.store'), [
            'name' => 'Kiran', 'phone' => '9000011111', 'source' => 'instagram', 'destination' => 'Coorg',
            'referrer' => 'contact:'.$ravi->id, 'campaign' => 'Monsoon reel',
        ])->assertSessionHasNoErrors()->assertRedirect();

        $lead = Lead::query()->sole();
        $this->assertSame(LeadSource::Instagram, $lead->source);
        $this->assertSame($ravi->id, $lead->referred_by_contact_id);

        $this->post(route('leads.convert', $lead))->assertSessionHasNoErrors()->assertRedirect();
        $enquiry = Enquiry::query()->sole();
        $this->assertSame($ravi->id, $enquiry->referred_by_contact_id);
        $this->assertSame(ReferralType::Partner, $enquiry->referral_type);
        $this->assertSame(LeadSource::Instagram, $enquiry->source);
        $this->assertSame('Monsoon reel', $enquiry->campaign);

        // A lead without a referrer still carries its source.
        $plain = Lead::factory()->create(['company_id' => $this->company->id, 'source' => LeadSource::WalkIn, 'destination' => 'Goa', 'phone' => '9000022222']);
        $this->post(route('leads.convert', $plain));
        $this->assertSame(LeadSource::WalkIn, Enquiry::query()->latest('id')->first()->source);
        $this->assertNull(Enquiry::query()->latest('id')->first()->referred_by_contact_id);
    }

    public function test_the_referral_picker_lists_contacts_then_unlinked_customers(): void
    {
        $this->contact(['name' => 'Ravi Agent']);
        $this->contact(['name' => 'Ravi Old', 'is_active' => false]);
        $linked = $this->customer(['name' => 'Ravi Linked']);
        $this->contact(['name' => 'Ravi Linked', 'customer_id' => $linked->id]);
        $this->customer(['name' => 'Ravi Customer']);
        Contact::factory()->create(['company_id' => Company::factory()->create()->id, 'name' => 'Ravi Elsewhere']);

        $items = collect($this->getJson(route('contacts.lookup', ['q' => 'Ravi']))->assertOk()->json('items'));

        $this->assertSame(['Ravi Agent', 'Ravi Linked', 'Ravi Customer'], $items->pluck('title')->all());
        $this->assertStringStartsWith('customer:', $items->last()['id']);
    }

    // ---------------------------------------------------------------- Figures

    public function test_referral_figures_count_each_enquiry_once_and_keep_value_apart_from_cash(): void
    {
        $ravi = $this->contact(['name' => 'Ravi']);

        // Two live bookings on one trip: one enquiry won, two bookings, value of both.
        $twice = $this->referral($ravi, [[10000, BookingStatus::Confirmed], [2500, BookingStatus::Completed]]);
        // Every booking cancelled: lost.
        $this->referral($ravi, [[8000, BookingStatus::Cancelled]]);
        // One cancelled and one live: still won, cancelled price left out.
        $this->referral($ravi, [[3000, BookingStatus::Cancelled], [4000, BookingStatus::Confirmed]]);
        // Marked lost, no trip.
        $this->referral($ravi, [], ['status' => EnquiryStatus::Lost]);
        // Still open.
        $this->referral($ravi);
        // Deleted: left out.
        $this->referral($ravi, [[999, BookingStatus::Confirmed]])->delete();

        $booking = $twice->trip->bookings->first();
        CustomerPayment::factory()->create(['company_id' => $this->company->id, 'booking_id' => $booking->id, 'amount' => 6000]);
        CustomerPayment::factory()->create(['company_id' => $this->company->id, 'booking_id' => $booking->id, 'amount' => 500, 'voided_at' => now()]);
        CustomerRefund::factory()->create(['company_id' => $this->company->id, 'booking_id' => $booking->id, 'amount' => 1000]);

        $row = app(ReferralStatsService::class)->byContact()->get($ravi->id);

        $this->assertSame(5, $row->referred);
        $this->assertSame(2, $row->won);
        $this->assertSame(2, $row->lost);
        $this->assertSame(1, $row->open);
        $this->assertSame(50.0, (float) $row->rate);
        $this->assertSame(3, $row->bookings);
        $this->assertSame(16500.0, $row->booked_value);
        $this->assertSame(5000.0, $row->collected);

        $this->get(route('contacts.show', $ravi))->assertSee(['16,500', '5,000']);
        $this->get(route('contacts.referrals'))->assertSee(['Ravi', '16,500', '50%']);
    }

    public function test_figures_group_by_source_campaign_type_and_destination_and_follow_the_period(): void
    {
        $ravi = $this->contact(['name' => 'Ravi']);
        $this->referral($ravi, [[1000, BookingStatus::Confirmed]], ['destination' => 'Goa', 'campaign' => 'Diwali', 'source' => LeadSource::Referral]);
        $this->referral($ravi, [], ['destination' => 'goa ', 'campaign' => 'diwali', 'source' => LeadSource::Referral]);
        $old = $this->referral($ravi, [], ['destination' => 'Ooty', 'source' => LeadSource::Referral]);
        $old->forceFill(['created_at' => now()->subYears(2)])->save();
        Enquiry::factory()->create(['company_id' => $this->company->id, 'customer_id' => $this->customer()->id, 'source' => LeadSource::Instagram]);

        $stats = app(ReferralStatsService::class);
        $this->assertSame(['goa' => 2], $stats->grouped('destination', ReferralStatsService::periodStart('12m'))->pluck('referred', 'group_key')->all());
        $this->assertSame(2, $stats->grouped('campaign')->sole()->referred);
        $this->assertSame(3, $stats->grouped('type')->sole()->referred);
        $this->assertSame(['referral' => 3, 'instagram' => 1], $stats->grouped('source', null, false)->pluck('referred', 'group_key')->all());
        $this->assertSame(2, $stats->totals(ReferralStatsService::periodStart('12m'))->referred);
        $this->assertSame(3, $stats->totals(null)->referred);

        foreach (array_keys(ReferralStatsService::GROUPS) as $by) {
            $this->get(route('contacts.referrals', ['by' => $by, 'period' => 'all']))->assertOk();
        }
        $this->get(route('contacts.overview'))->assertOk()->assertSee(['Referral', 'Instagram', 'Goa']);
    }

    public function test_figures_never_include_another_company(): void
    {
        $other = Company::factory()->create();
        $theirContact = Contact::factory()->create(['company_id' => $other->id]);
        $customer = Customer::factory()->create(['company_id' => $other->id]);
        Enquiry::factory()->create(['company_id' => $other->id, 'customer_id' => $customer->id, 'referred_by_contact_id' => $theirContact->id]);

        $this->assertSame(0, app(ReferralStatsService::class)->totals()->referred);
        $this->assertSame(0, app(ReferralStatsService::class)->totals(null, false)->referred);
    }

    public function test_the_overview_answers_who_to_thank_reconnect_with_and_who_went_quiet(): void
    {
        $thank = $this->contact(['name' => 'Thank Me', 'last_contacted_at' => now()->subDays(40)]);
        $this->referral($thank, [[5000, BookingStatus::Confirmed]]);

        $quiet = $this->contact(['name' => 'Quiet Agent', 'last_contacted_at' => now()->subDays(100)]);
        $this->referral($quiet)->forceFill(['created_at' => now()->subDays(300)])->save();

        $customerContact = $this->contact(['name' => 'Asha Customer', 'customer_id' => $this->customer()->id, 'category' => ContactCategory::PastCustomer, 'last_contacted_at' => now()]);
        $this->referral($customerContact);

        $this->get(route('contacts.overview', ['period' => 'all']))->assertOk()
            ->assertSee(['Say thanks', 'Thank Me', 'Reconnect', 'Quiet Agent', 'Used to send work, now quiet', 'Customers who referred others', 'Asha Customer']);

        $this->get(route('contacts.show', $thank))->assertSee(['Say thank you', 'Mark as thanked']);
        $this->post(route('contact-interactions.store', $thank), ['kind' => 'whatsapp', 'summary' => 'Thanked them'])->assertRedirect();
        $this->get(route('contacts.show', $thank))->assertDontSee('Say thank you');

        $this->get(route('contacts.index', ['view' => 'quiet']))->assertSee('Quiet Agent')->assertDontSee('Thank Me');
        $this->get(route('contacts.index', ['view' => 'referring']))->assertSee(['Quiet Agent', 'Thank Me']);
    }

    public function test_someone_to_thank_is_not_also_listed_to_reconnect_with(): void
    {
        $contact = $this->contact(['name' => 'Busy Partner', 'last_contacted_at' => now()->subDays(100)]);
        $this->referral($contact, [[5000, BookingStatus::Confirmed]]);

        $next = app(ContactInsightsService::class)->nextActions();

        $this->assertSame(['thank'], $next['rows']->pluck('kind')->all());
        $this->assertSame(1, $next['total']);
        $this->get(route('contacts.overview'))->assertSee('Say thanks')->assertDontSee('Reconnect');
    }

    public function test_long_lists_are_capped_but_counted_in_full(): void
    {
        foreach (range(1, 9) as $i) {
            $this->referral($this->contact(['name' => "Partner {$i}", 'last_contacted_at' => now()->subDays(100)]));
        }

        $this->get(route('contacts.overview'))->assertOk()
            ->assertSee(['All 9 contacts who referred', 'See all 9', 'Showing 8 of 9']);
    }

    // ---------------------------------------------------------------- Commission

    public function test_commission_is_recorded_once_and_kept_out_of_money_figures(): void
    {
        $ravi = $this->contact(['name' => 'Ravi']);
        $enquiry = $this->referral($ravi, [[10000, BookingStatus::Confirmed]]);
        $booking = $enquiry->trip->bookings->first();
        $profit = $booking->fresh()->profit();
        $balance = $booking->fresh()->amountRemaining();

        $this->post(route('referral-commissions.store', $enquiry), ['amount' => 500, 'status' => 'owed'])->assertSessionHasNoErrors();
        $this->post(route('referral-commissions.store', $enquiry), ['amount' => 700, 'status' => 'owed'])
            ->assertSessionHasErrors(['amount' => 'A commission is already recorded for this referral. Change that one instead.'], null, 'commission');
        $this->assertSame(1, ReferralCommission::query()->count());

        $commission = ReferralCommission::query()->sole();
        $this->patch(route('referral-commissions.update', $commission), ['amount' => 500, 'status' => 'paid'])->assertSessionHasErrors('paid_on');
        $this->patch(route('referral-commissions.update', $commission), ['amount' => 500, 'status' => 'paid', 'paid_on' => now()->format('Y-m-d'), 'paid_method' => 'upi'])->assertSessionHasNoErrors();
        $this->assertSame(CommissionStatus::Paid, $commission->fresh()->status);

        $this->delete(route('referral-commissions.destroy', $commission))->assertSessionHasErrors([], null, 'commission');
        $this->assertNotNull($commission->fresh());

        // A later change to a paid commission keeps what it was in the log.
        $this->patch(route('referral-commissions.update', $commission), ['amount' => 450, 'status' => 'paid', 'paid_on' => now()->format('Y-m-d')])->assertSessionHasNoErrors();
        $this->assertSame('Commission changed to 450.00 (was 500.00, Paid).', Activity::query()->latest('id')->value('description'));
        $this->patch(route('referral-commissions.update', $commission), ['amount' => 500, 'status' => 'paid', 'paid_on' => now()->format('Y-m-d')])->assertSessionHasNoErrors();

        $this->assertSame($profit, $booking->fresh()->profit());
        $this->assertSame($balance, $booking->fresh()->amountRemaining());
        $this->assertSame(10000.0, app(ReferralStatsService::class)->byContact()->get($ravi->id)->booked_value);
        $this->get(route('contacts.show', $ravi))->assertSee(['Commission paid', '500']);
        $this->get(route('contacts.referrals'))->assertSee('500 paid');
    }

    public function test_commission_needs_a_referrer_and_blocks_moving_the_credit(): void
    {
        $plain = Enquiry::factory()->create(['company_id' => $this->company->id, 'customer_id' => $this->customer()->id]);
        $this->post(route('referral-commissions.store', $plain), ['amount' => 100, 'status' => 'owed'])->assertStatus(422);

        $ravi = $this->contact(['name' => 'Ravi']);
        $meera = $this->contact(['name' => 'Meera']);
        $enquiry = $this->referral($ravi);
        $this->post(route('referral-commissions.store', $enquiry), ['amount' => 100, 'status' => 'owed']);

        $this->put(route('enquiries.update', $enquiry), ['destination' => 'Goa', 'status' => 'new', 'referral_shown' => 1, 'referrer' => 'contact:'.$meera->id])
            ->assertSessionHasErrors('referrer');
        $this->assertSame($ravi->id, $enquiry->fresh()->referred_by_contact_id);

        // Not paid yet: it can be removed, and then the credit can move.
        $this->delete(route('referral-commissions.destroy', ReferralCommission::query()->sole()))->assertSessionHasNoErrors();
        $this->put(route('enquiries.update', $enquiry), ['destination' => 'Goa', 'status' => 'new', 'referral_shown' => 1, 'referrer' => 'contact:'.$meera->id])
            ->assertSessionHasNoErrors();
        $this->assertSame($meera->id, $enquiry->fresh()->referred_by_contact_id);
    }

    // ---------------------------------------------------------------- Isolation and authorization

    public function test_another_companys_contacts_cannot_be_used_or_reached(): void
    {
        $other = Company::factory()->create();
        $theirs = Contact::factory()->create(['company_id' => $other->id, 'name' => 'Their Agent']);
        $theirCustomer = Customer::factory()->create(['company_id' => $other->id]);
        $theirEnquiry = Enquiry::factory()->create(['company_id' => $other->id, 'customer_id' => $theirCustomer->id, 'referred_by_contact_id' => $theirs->id]);
        $customer = $this->customer();

        $this->post(route('enquiries.store'), ['customer_id' => $customer->id, 'destination' => 'Goa', 'referrer' => 'contact:'.$theirs->id])->assertSessionHasErrors('referrer');
        $this->post(route('enquiries.store'), ['customer_id' => $customer->id, 'destination' => 'Goa', 'referrer' => 'customer:'.$theirCustomer->id])->assertSessionHasErrors('referrer');
        $this->post(route('contacts.store'), ['name' => 'X', 'category' => 'agent', 'customer_id' => $theirCustomer->id, 'introduced_by_contact_id' => 'contact:'.$theirs->id])
            ->assertSessionHasErrors(['customer_id', 'introduced_by_contact_id']);
        $this->post(route('contacts.from-customer', $theirCustomer))->assertNotFound();

        $mine = $this->contact();
        $this->post(route('contact-interactions.store', $mine), ['kind' => 'call', 'summary' => 'x', 'enquiry_id' => $theirEnquiry->id])->assertSessionHasErrors('enquiry_id');
        $this->post(route('referral-commissions.store', $theirEnquiry), ['amount' => 1, 'status' => 'owed'])->assertNotFound();

        $this->getJson(route('contacts.lookup', ['q' => 'Their']))->assertJsonPath('total', 0);
        $this->getJson(route('duplicates.lookup', ['kind' => 'contact', 'phone' => $theirs->phone]))->assertJsonPath('items', []);
        $this->assertSame(0, Contact::query()->count() - 1);
    }

    public function test_only_company_staff_reach_contacts(): void
    {
        $admin = User::factory()->create(['company_id' => null]);
        $admin->assignRole('super_admin');

        $this->actingAs($admin)->get(route('contacts.overview'))->assertForbidden();
        $this->actingAs($admin)->get(route('contacts.index'))->assertForbidden();
        auth()->logout();
        $this->get(route('contacts.index'))->assertRedirect(route('login'));
    }

    // ---------------------------------------------------------------- Query counts

    public function test_pages_do_not_run_a_query_per_contact(): void
    {
        $count = function (string $url): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->get($url)->assertOk();
            $queries = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $queries;
        };

        $seed = function (int $how) {
            foreach (range(1, $how) as $i) {
                $contact = $this->contact(['name' => "Partner {$i}", 'tags' => ['goa'], 'last_contacted_at' => now()->subDays(80)]);
                $this->referral($contact, [[1000, BookingStatus::Confirmed]]);
                FollowUp::factory()->create(['company_id' => $this->company->id, 'followupable_type' => Contact::class, 'followupable_id' => $contact->id, 'created_by' => $this->user->id, 'due_at' => now()->subHour()]);
                ContactInteraction::factory()->create(['company_id' => $this->company->id, 'contact_id' => $contact->id]);
            }
        };

        // Both sizes are past every list's cap, so only the number of contacts differs.
        $seed(10);
        $this->get(route('contacts.index'))->assertOk(); // roles and settings load once per test
        $few = [$count(route('contacts.index')), $count(route('contacts.overview')), $count(route('contacts.referrals'))];
        $seed(10);
        $many = [$count(route('contacts.index')), $count(route('contacts.overview')), $count(route('contacts.referrals'))];

        $this->assertSame($few, $many);
    }
}
