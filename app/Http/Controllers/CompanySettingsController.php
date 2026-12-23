<?php

namespace App\Http\Controllers;

use App\Http\Requests\Company\UpdateCompanySettingsRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** A company's admin keeps their own contact details and standard terms up to date. */
class CompanySettingsController extends Controller
{
    private const LABELS = ['phone' => 'phone', 'email' => 'email', 'address' => 'address', 'quotation_terms' => 'quotation terms',
        'gstin' => 'GST number', 'state_code' => 'state', 'default_tax_rate' => 'usual tax %', 'sac_code' => 'SAC code', 'upi_id' => 'UPI ID', 'document_retention_days' => 'how long trip files are kept'];

    public function edit(Request $request): View
    {
        $company = $request->user()->company;
        $this->authorize('updateSettings', $company);

        return view('company_settings.edit', compact('company'));
    }

    public function update(UpdateCompanySettingsRequest $request): RedirectResponse
    {
        $company = $request->user()->company;
        $changed = array_intersect_key(self::LABELS, $company->fill($request->validated())->getDirty());
        $company->save();

        if ($changed) {
            activity()->performedOn($company)->causedBy($request->user())
                ->log('Company settings changed: '.implode(', ', $changed).'.');
        }

        return redirect()->route('company-settings.edit')->with('status', 'Company settings saved.');
    }
}
