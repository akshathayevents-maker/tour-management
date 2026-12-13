<?php

namespace App\Http\Controllers;

use App\Enums\SupplierAvailabilityType;
use App\Http\Requests\SupplierAvailability\StoreSupplierAvailabilityRequest;
use App\Models\Supplier;
use App\Models\SupplierAvailability;
use App\Services\SupplierAvailabilityService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;

class SupplierAvailabilityController extends Controller
{
    public function store(StoreSupplierAvailabilityRequest $request, Supplier $supplier, SupplierAvailabilityService $availability): RedirectResponse|JsonResponse
    {
        $notice = $availability->markNotAvailable($supplier, $request->validated(), $request->user()->id);

        activity()->performedOn($supplier)->causedBy($request->user())
            ->log("Marked not available: {$notice->summary()}.");

        $message = "{$supplier->name} is marked not available for {$notice->datesLabel()}.";

        // The booking form and the supplier list mark a supplier without leaving the page.
        if ($request->expectsJson()) {
            return response()->json(['message' => $message], 201);
        }

        return redirect()->route('suppliers.show', $supplier)->with('status', $message);
    }

    public function destroy(SupplierAvailability $supplierAvailability): RedirectResponse
    {
        $supplier = $supplierAvailability->supplier;
        $this->authorize('update', $supplier);

        $supplierAvailability->delete();

        $wasUnavailable = $supplierAvailability->type === SupplierAvailabilityType::Unavailable;

        activity()->performedOn($supplier)->causedBy(request()->user())
            ->log($wasUnavailable ? "No longer marked not available: {$supplierAvailability->summary()}." : 'Availability note removed.');

        return redirect()
            ->route('suppliers.show', $supplier)
            ->with('status', $wasUnavailable
                ? "{$supplier->name} is no longer marked not available for {$supplierAvailability->datesLabel()}."
                : 'Note removed.');
    }
}
