<?php

namespace App\Http\Controllers;

use App\Enums\QuotationVersionStatus;
use App\Http\Requests\ShareOnWhatsAppRequest;
use App\Models\QuotationVersion;
use App\Models\Scopes\CompanyScope;
use App\Services\QuotationVersionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;
use InvalidArgumentException;

/** The customer's read-only quotation link, and sending it over WhatsApp. */
class QuotationShareController extends Controller
{
    /** Opens WhatsApp with the link ready to send. A draft is sent (and locked) first. */
    public function store(ShareOnWhatsAppRequest $request, QuotationVersion $quotationVersion, QuotationVersionService $versions): RedirectResponse
    {
        $this->authorize('update', $quotationVersion->quotation);

        $wasDraft = $quotationVersion->isEditable();

        try {
            $token = $versions->share($quotationVersion);
        } catch (InvalidArgumentException $e) {
            return redirect()->route('quotation-versions.show', $quotationVersion)
                ->withInput()->withErrors(['share' => $e->getMessage()]);
        }

        $number = $quotationVersion->version_number;
        $events = $wasDraft ? ["Quotation V{$number} sent.", "Quotation V{$number} shared by WhatsApp."] : ["Quotation V{$number} shared by WhatsApp."];

        foreach ($events as $event) {
            activity()->performedOn($quotationVersion)->causedBy($request->user())->log($event);
            activity()->performedOn($quotationVersion->quotation->trip)->causedBy($request->user())->log($event);
        }

        return $request->openWhatsApp(route('quotations.public', $token));
    }

    public function destroy(QuotationVersion $quotationVersion): RedirectResponse
    {
        $this->authorize('update', $quotationVersion->quotation);

        $quotationVersion->forceFill(['share_token' => null])->save();

        activity()->performedOn($quotationVersion)->causedBy(request()->user())
            ->log("Customer link for quotation V{$quotationVersion->version_number} turned off.");

        return redirect()->route('quotation-versions.show', $quotationVersion)
            ->with('status', 'Customer link turned off. Anyone who has it can no longer open it.');
    }

    /**
     * Public page: no login, found only by its token. The company scope is
     * lifted because the reader may be signed in to a different company.
     */
    public function show(string $token): Response
    {
        $anyCompany = fn ($query) => $query->withoutGlobalScope(CompanyScope::class);

        $version = QuotationVersion::withoutGlobalScope(CompanyScope::class)
            ->where('share_token', $token)
            ->where('status', '!=', QuotationVersionStatus::Draft)
            ->with([
                'lineItems' => $anyCompany,
                'quotation' => $anyCompany,
                'quotation.company',
                'quotation.trip' => $anyCompany,
                'quotation.trip.customer' => $anyCompany,
            ])
            ->firstOrFail();

        $trip = $version->quotation->trip;
        abort_unless($version->quotation->company?->is_active && $trip?->customer, 404);

        return response()
            ->view('quotation_versions.public', [
                'version' => $version,
                'trip' => $trip,
                'company' => $version->quotation->company,
            ])
            // The address is the key, so keep it out of search and referrers.
            ->header('X-Robots-Tag', 'noindex, nofollow')
            ->header('Referrer-Policy', 'no-referrer')
            ->header('Cache-Control', 'private, no-store');
    }
}
