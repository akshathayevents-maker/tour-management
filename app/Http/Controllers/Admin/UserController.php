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
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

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
            ->when($request->filled('q'), fn ($query) => $query->where(fn ($query) => $query
                ->whereLike('name', "%{$request->string('q')}%")
                ->orWhereLike('email', "%{$request->string('q')}%")))
            ->when(in_array($request->input('status'), ['active', 'inactive'], true),
                fn ($query) => $query->where('is_active', $request->input('status') === 'active'))
            ->latest()
            ->latest('id')
            ->paginate(20)
            ->withQueryString();

        return view('admin.users.index', [
            'users' => $users,
            'totalUsers' => User::count(),
            'activeUsers' => User::where('is_active', true)->count(),
        ]);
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

    /** For an invite that expired or got lost, or a forgotten password. */
    public function sendLink(Request $request, User $user): RedirectResponse
    {
        $this->authorize('update', $user);

        if (! $user->is_active || ($user->company && ! $user->company->is_active)) {
            return back()->with('warning', "{$user->name} cannot sign in right now. Activate the user and their company first.");
        }

        try {
            $status = Password::sendResetLink(['email' => $user->email]);
        } catch (TransportExceptionInterface $e) {
            report($e);

            return back()->with('warning', "The email to {$user->email} could not be sent. Try again in a minute.");
        }

        if ($status !== Password::RESET_LINK_SENT) {
            return back()->with('warning', $status === Password::RESET_THROTTLED
                ? "{$user->name} was sent a link less than a minute ago. Wait a moment before sending another."
                : trans($status));
        }

        activity()->performedOn($user)->causedBy($request->user())
            ->log("New password link sent to \"{$user->name}\".");

        return back()->with('status', "New link sent to {$user->email}. Older links no longer work.");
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

    public function toggleActive(Request $request, User $user, OwnershipService $ownership): RedirectResponse
    {
        $this->authorize('update', $user);

        // Nobody can lock themselves out: there may be no one left to let them back in.
        if ($user->is($request->user())) {
            return back()->with('warning', 'You cannot deactivate your own account. Ask another admin to do it.');
        }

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
