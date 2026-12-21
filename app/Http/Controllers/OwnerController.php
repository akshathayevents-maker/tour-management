<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\OwnershipService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Changes who looks after one record. */
class OwnerController extends Controller
{
    public function update(Request $request, string $type, string $key, OwnershipService $ownership): RedirectResponse
    {
        // Scoped find: 404s if the record belongs to another company.
        $record = OwnershipService::TYPES[$type]::findByKey($key);
        $this->authorize('update', $record);

        $validated = $request->validate([
            'owner_id' => ['present', 'nullable', Rule::exists(User::class, 'id')
                ->where('company_id', $record->company_id)->where('is_active', true)],
        ], ['owner_id.exists' => 'Choose someone who can still sign in.']);

        $owner = filled($validated['owner_id']) ? User::findOrFail($validated['owner_id']) : null;
        $moved = $ownership->assign($record, $owner);

        $message = $owner ? "{$owner->name} now looks after this" : 'Nobody looks after this now';

        return back()->with('status', $message.($moved ? ', including '.$ownership->describe($moved) : '').'.');
    }
}
