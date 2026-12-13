<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreUserRequest;
use App\Models\Company;
use App\Models\User;
use App\Services\OwnershipService;
use App\Services\UserProvisioningService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Staff management: super admin sees/creates across all companies,
 * company admin is scoped to their own company (enforced by the
 * CompanyScope global scope + UserPolicy — not by trusting request input).
 */
class UserController extends Controller
{
    public function index(Request $request): View
    {
        $this->authorize('viewAny', User::class);

        $users = User::query()
            ->with('company', 'roles')
            ->when($request->filled('q'), function ($query) use ($request) {
                $search = $request->string('q');
                $query->where(function ($query) use ($search) {
                    $query->where('name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%");
                });
            })
            ->latest()
            ->paginate(20)
            ->withQueryString();

        return view('admin.users.index', compact('users'));
    }

    public function create(): View
    {
        $this->authorize('create', User::class);

        $companies = auth()->user()->isSuperAdmin()
            ? Company::query()->orderBy('name')->get()
            : collect();

        return view('admin.users.create', compact('companies'));
    }

    public function store(StoreUserRequest $request, UserProvisioningService $provisioning): RedirectResponse
    {
        $companyId = auth()->user()->isSuperAdmin()
            ? $request->integer('company_id')
            : auth()->user()->company_id;

        $user = $provisioning->createStaffUser([
            'name' => $request->string('name')->value(),
            'email' => $request->string('email')->value(),
            'role' => $request->string('role')->value(),
            'company_id' => $companyId,
        ]);

        activity()->performedOn($user)->causedBy(request()->user())
            ->log("User \"{$user->name}\" provisioned.");

        return redirect()
            ->route('admin.users.index')
            ->with('status', "User \"{$user->name}\" invited.");
    }

    /** Where a leaver's (or a holidaying colleague's) open work goes. */
    public function handOver(User $user, OwnershipService $ownership): View
    {
        $this->authorize('update', $user);
        abort_if($user->company_id === null, 404);

        return view('admin.users.hand-over', [
            'user' => $user,
            'work' => $ownership->openWork($user),
            'staff' => $ownership->staff($user->company_id)->where('id', '!=', $user->id),
        ]);
    }

    public function storeHandOver(Request $request, User $user, OwnershipService $ownership): RedirectResponse
    {
        $this->authorize('update', $user);
        abort_if($user->company_id === null, 404);

        $request->validate([
            'to' => ['required', Rule::notIn([$user->id]), Rule::exists(User::class, 'id')
                ->where('company_id', $user->company_id)->where('is_active', true)],
        ], ['to.*' => 'Choose who takes over.']);

        $to = User::findOrFail($request->integer('to'));
        $moved = $ownership->handOver($user, $to);

        if ($moved) {
            activity()->performedOn($user)->causedBy($request->user())
                ->log("Work handed over from {$user->name} to {$to->name}: {$ownership->describe($moved)}.");
        }

        return redirect()->route('admin.users.index')
            ->with('status', $moved ? "{$to->name} now looks after {$ownership->describe($moved)}." : "{$user->name} had no open work.");
    }

    public function toggleActive(User $user, OwnershipService $ownership): RedirectResponse
    {
        $this->authorize('update', $user);

        $user->update(['is_active' => ! $user->is_active]);

        $event = $user->is_active ? 'activated' : 'deactivated';
        activity()->performedOn($user)->causedBy(request()->user())
            ->log("User \"{$user->name}\" {$event}.");

        if (! $user->is_active && $user->company_id && $work = $ownership->openWork($user)) {
            return redirect()->route('admin.users.hand-over', $user)
                ->with('status', "User deactivated. {$user->name} still looks after {$ownership->describe($work)}.");
        }

        return back()->with('status', $user->is_active ? 'User activated.' : 'User deactivated.');
    }
}
