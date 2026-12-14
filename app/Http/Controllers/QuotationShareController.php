<?php

namespace App\Http\Controllers;

use App\Enums\QuotationVersionStatus;
use App\Http\Requests\Quotation\AskForChangeRequest;
use App\Http\Requests\ShareOnWhatsAppRequest;
use App\Models\QuotationVersion;
use App\Models\Scopes\CompanyScope;
use App\Services\QuotationVersionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use InvalidArgumentException;

/** The customer's quotation link: sending it over WhatsApp, reading it and answering it. */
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

    /** Public page: no login, found only by its token. */
    public function show(Request $request, string $token): Response
    {
        $version = $this->find($token);

        return response()
            ->view('quotation_versions.public', [
                'version' => $version,
                'trip' => $version->quotation->trip,
                'company' => $version->quotation->company,
                'token' => $token,
                'isStaff' => $this->isStaff($request, $version),
            ])
            // The address is the key, so keep it out of search and referrers.
            ->header('X-Robots-Tag', 'noindex, nofollow')
            ->header('Referrer-Policy', 'no-referrer')
            ->header('Cache-Control', 'private, no-store');
    }

    public function accept(Request $request, string $token, QuotationVersionService $versions): RedirectResponse
    {
        $version = $this->find($token);
        abort_if($this->isStaff($request, $version), 403, 'Only the customer can answer here.');

        // When it is no longer open, the page itself says why.
        $versions->acceptByCustomer($version);

        return redirect()->to(route('quotations.public', $token).'#answer');
    }

    public function askForChange(AskForChangeRequest $request, string $token, QuotationVersionService $versions): RedirectResponse
    {
        $version = $this->find($token);
        abort_if($this->isStaff($request, $version), 403, 'Only the customer can answer here.');

        $text = $request->validated('change_request');
        $back = redirect()->to(route('quotations.public', $token).'#answer');

        return $versions->changeAskedByCustomer($version, $text)
            ? $back
            // Keep their words, so they can still send them another way.
            : $back->with('unsent', $text);
    }

    /** The company scope is lifted because the reader may be signed in to a different company. */
    private function find(string $token): QuotationVersion
    {
        $anyCompany = fn ($query) => $query->withoutGlobalScope(CompanyScope::class);

        $version = QuotationVersion::withoutGlobalScope(CompanyScope::class)
            ->where('share_token', $token)
            ->where('status', '!=', QuotationVersionStatus::Draft)
            ->with([
                'lineItems' => $anyCompany,
                'quotation' => $anyCompany,
                'quotation.company',
                'quotation.versions' => $anyCompany,
                'quotation.trip' => $anyCompany,
                'quotation.trip.customer' => $anyCompany,
            ])
            ->firstOrFail();

        abort_unless($version->quotation->company?->is_active && $version->quotation->trip?->customer, 404);

        return $version;
    }

    /** Staff checking the link must not answer in the customer's name by accident. */
    private function isStaff(Request $request, QuotationVersion $version): bool
    {
        $user = $request->user();

        return $user !== null && ($user->company_id === $version->company_id || $user->isSuperAdmin());
    }
}
