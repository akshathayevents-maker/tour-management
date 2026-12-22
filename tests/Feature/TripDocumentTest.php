<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Trip;
use App\Models\TripDocument;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** Files kept with a trip stay private to the trip's own company. */
class TripDocumentTest extends TestCase
{
    use RefreshDatabase;

    private Trip $trip;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake(TripDocument::DISK);
        $this->seed(RolesAndPermissionsSeeder::class);
        $own = ['company_id' => Company::factory()->create()->id];
        $user = User::factory()->create([...$own, 'name' => 'Priya']);
        $user->assignRole('company_user');
        $this->actingAs($user);

        $customer = Customer::factory()->create($own);
        $this->trip = Trip::factory()->create([...$own, 'customer_id' => $customer->id]);
    }

    private function upload(?UploadedFile $file = null, array $data = []): TestResponse
    {
        return $this->post(route('trip-documents.store', $this->trip), [
            'document' => $file ?? UploadedFile::fake()->create('aadhaar.pdf', 300, 'application/pdf'),
            'kind' => 'id_proof',
            ...$data,
        ]);
    }

    public function test_a_file_is_kept_privately_and_opens_for_the_company(): void
    {
        $this->upload(null, ['label' => "Asha's Aadhaar"])->assertSessionHasNoErrors();

        $document = TripDocument::firstOrFail();
        $this->assertSame('aadhaar.pdf', $document->original_name);
        $this->assertStringStartsWith("trip-documents/{$this->trip->company_id}/{$this->trip->id}/", $document->path);
        $this->assertStringNotContainsString('aadhaar', $document->path);
        Storage::disk(TripDocument::DISK)->assertExists($document->path);

        $this->get(route('trips.show', $this->trip))->assertOk()->assertSee(["Asha's Aadhaar", 'aadhaar.pdf', 'Priya'], false);

        $response = $this->get(route('trip-documents.show', $document))->assertOk();
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringContainsString('inline', $response->headers->get('Content-Disposition'));
    }

    public function test_the_documents_panel_is_on_the_booked_trip_page_too(): void
    {
        Booking::factory()->create(['company_id' => $this->trip->company_id, 'customer_id' => $this->trip->customer_id, 'trip_id' => $this->trip->id]);
        $this->upload(UploadedFile::fake()->create('ticket.jpg', 200, 'image/jpeg'), ['kind' => 'ticket'])->assertSessionHasNoErrors();

        $this->get(route('trips.show', $this->trip))->assertOk()->assertSee(['Documents', 'ticket.jpg', '1 file kept']);
    }

    public function test_only_pdfs_and_photos_of_a_sensible_size_are_accepted(): void
    {
        $this->upload(UploadedFile::fake()->create('evil.html', 5, 'text/html'))->assertSessionHasErrors('document');
        $this->upload(UploadedFile::fake()->create('run.php', 5, 'application/x-php'))->assertSessionHasErrors('document');
        $this->upload(UploadedFile::fake()->create('big.pdf', TripDocument::MAX_KB + 1, 'application/pdf'))->assertSessionHasErrors('document');
        $this->upload(null, ['kind' => 'secret'])->assertSessionHasErrors('kind');
        $this->post(route('trip-documents.store', $this->trip), ['kind' => 'other'])->assertSessionHasErrors('document');

        $this->assertSame(0, TripDocument::count());
    }

    public function test_removing_a_document_deletes_the_file(): void
    {
        $this->upload();
        $document = TripDocument::firstOrFail();

        $this->delete(route('trip-documents.destroy', $document))->assertSessionHasNoErrors();

        $this->assertSame(0, TripDocument::count());
        Storage::disk(TripDocument::DISK)->assertMissing($document->path);
    }

    public function test_another_company_can_neither_open_nor_remove_nor_add(): void
    {
        $this->upload();
        $document = TripDocument::firstOrFail();

        $stranger = User::factory()->create(['company_id' => Company::factory()->create()->id]);
        $stranger->assignRole('company_user');
        $this->actingAs($stranger);

        $this->get(route('trip-documents.show', $document))->assertNotFound();
        $this->delete(route('trip-documents.destroy', $document))->assertNotFound();
        $this->upload()->assertNotFound();
        $this->get('/trip-documents/'.$document->id)->assertNotFound();

        Storage::disk(TripDocument::DISK)->assertExists($document->path);
        $this->assertSame(1, TripDocument::withoutGlobalScopes()->count());
    }

    public function test_guests_cannot_open_documents(): void
    {
        $this->upload();
        $document = TripDocument::firstOrFail();
        auth()->logout();

        $this->get(route('trip-documents.show', $document))->assertRedirect(route('login'));
    }
}
