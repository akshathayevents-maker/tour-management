<?php

namespace Tests\Feature;

use App\Enums\QuotationVersionStatus;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Quotation;
use App\Models\QuotationLineItem;
use App\Models\QuotationVersion;
use App\Models\Trip;
use App\Models\User;
use App\Support\WhatsApp;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Sharing a quotation over WhatsApp, and the page the customer opens. */
class QuotationShareTest extends TestCase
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
        $this->actingAs($this->user);
    }

    private function staff(Company $company): User
    {
        $user = User::factory()->create(['company_id' => $company->id]);
        $user->assignRole('company_user');

        return $user;
    }

    private function version(array $attributes = []): QuotationVersion
    {
        $own = ['company_id' => $this->company->id];
        $customer = Customer::factory()->create([...$own, 'name' => 'Meera', 'phone' => '9845012345', 'whatsapp' => null, 'email' => 'meera.private@example.test']);
        $trip = Trip::factory()->create([...$own, 'customer_id' => $customer->id, 'destination' => 'Munnar']);
        $quotation = Quotation::factory()->create([...$own, 'trip_id' => $trip->id]);
        $version = QuotationVersion::factory()->create([...$own, 'quotation_id' => $quotation->id, ...$attributes]);
        QuotationLineItem::factory()->create([...$own, 'quotation_version_id' => $version->id, 'description' => 'Lake resort', 'sell_price' => 12500, 'cost' => 8321]);

        return $version;
    }

    private function share(QuotationVersion $version, array $data = []): TestResponse
    {
        return $this->post(route('quotation-versions.share', $version), ['phone' => '98450 12345', 'message' => 'Hello Meera', ...$data]);
    }

    private function publicPage(QuotationVersion $version): TestResponse
    {
        return $this->get(route('quotations.public', $version->refresh()->share_token));
    }

    public function test_sharing_a_draft_sends_it_and_opens_whatsapp_with_the_link(): void
    {
        $version = $this->version();

        $response = $this->share($version);

        $version->refresh();
        $this->assertSame(QuotationVersionStatus::Sent, $version->status);
        $this->assertSame(40, strlen($version->share_token));
        $response->assertRedirect('https://wa.me/919845012345?text='.rawurlencode("Hello Meera\n\n".route('quotations.public', $version->share_token)));
    }

    public function test_sharing_again_keeps_the_same_link(): void
    {
        $version = $this->version();
        $this->share($version);
        $token = $version->refresh()->share_token;

        $this->share($version)->assertRedirectContains($token);
        $this->assertSame($token, $version->refresh()->share_token);
    }

    public function test_versions_no_longer_on_offer_cannot_be_shared(): void
    {
        foreach ([
            ['status' => QuotationVersionStatus::Rejected],
            ['status' => QuotationVersionStatus::Superseded],
            ['status' => QuotationVersionStatus::Sent, 'valid_until' => now()->subDay()],
        ] as $attributes) {
            $version = $this->version($attributes);
            $this->share($version)->assertSessionHasErrors('share');
            $this->assertNull($version->refresh()->share_token);
        }
    }

    public function test_a_wrong_number_is_refused_and_leaves_the_draft_open(): void
    {
        $version = $this->version();

        $this->share($version, ['phone' => '12'])->assertSessionHasErrors('phone');

        $this->assertSame(QuotationVersionStatus::Draft, $version->refresh()->status);
        $this->get(route('quotation-versions.show', $version))->assertOk()->assertSee('Finalise and open WhatsApp');
    }

    public function test_a_quotation_is_still_open_on_its_last_valid_day(): void
    {
        $this->assertFalse($this->version(['status' => QuotationVersionStatus::Sent, 'valid_until' => now()])->isExpired());
        $this->assertTrue($this->version(['status' => QuotationVersionStatus::Sent, 'valid_until' => now()->subDay()])->isExpired());
    }

    public function test_the_customer_page_needs_no_login_and_hides_internal_details(): void
    {
        $version = $this->version();
        $this->share($version);
        auth()->logout();

        $this->publicPage($version)->assertOk()
            ->assertSee(['Blue Sail Travels', 'Munnar', 'Meera', 'Lake resort', '12,500.00', 'Ask a question on WhatsApp'])
            ->assertDontSee(['8,321', '8321', '9845012345', 'meera.private@example.test'])
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->assertHeader('Referrer-Policy', 'no-referrer');
    }

    public function test_the_customer_page_opens_for_staff_of_another_company(): void
    {
        $version = $this->version();
        $this->share($version);

        $this->actingAs($this->staff(Company::factory()->create()));
        $this->publicPage($version)->assertOk()->assertSee(['Lake resort', 'Meera']);
    }

    public function test_the_customer_page_says_when_the_offer_ended(): void
    {
        $version = $this->version();
        $this->share($version);

        $version->refresh()->forceFill(['status' => QuotationVersionStatus::Superseded])->save();
        $this->publicPage($version)->assertOk()->assertSee('replaced by a newer one');

        $version->forceFill(['status' => QuotationVersionStatus::Sent, 'valid_until' => now()->subDay()])->save();
        $this->publicPage($version)->assertOk()->assertSee('for an updated price');
    }

    public function test_the_link_stops_working_when_turned_off_or_the_company_is_inactive(): void
    {
        $version = $this->version();
        $this->share($version);
        $this->get(route('quotation-versions.show', $version))->assertOk()->assertSee('Turn off link');
        $token = $version->refresh()->share_token;

        $this->company->forceFill(['is_active' => false])->save();
        $this->get(route('quotations.public', $token))->assertNotFound();
        $this->company->forceFill(['is_active' => true])->save();

        $this->delete(route('quotation-versions.unshare', $version))->assertRedirect();
        $this->get(route('quotations.public', $token))->assertNotFound();
        $this->get('/q/'.str_repeat('a', 40))->assertNotFound();
    }

    public function test_another_company_cannot_share_or_turn_off_the_link(): void
    {
        $version = $this->version();
        $this->share($version);
        $token = $version->refresh()->share_token;
        $this->actingAs($this->staff(Company::factory()->create()));

        $this->share($version)->assertNotFound();
        $this->delete(route('quotation-versions.unshare', $version))->assertNotFound();
        $this->assertSame($token, QuotationVersion::withoutGlobalScopes()->find($version->id)->share_token);
    }

    #[DataProvider('numbers')]
    public function test_phone_numbers_become_international(?string $saved, ?string $expected): void
    {
        $this->assertSame($expected, WhatsApp::number($saved));
    }

    public static function numbers(): array
    {
        return [
            'local' => ['98450 12345', '919845012345'],
            'leading zero' => ['09845012345', '919845012345'],
            'plus' => ['+44 7700 900123', '447700900123'],
            'double zero' => ['0044 7700 900123', '447700900123'],
            'already has code' => ['919845012345', '919845012345'],
            'too short' => ['123', null],
            'missing' => [null, null],
        ];
    }
}
