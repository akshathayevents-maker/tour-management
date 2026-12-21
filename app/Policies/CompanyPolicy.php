<?php

namespace App\Policies;

use App\Models\Company;
use App\Models\User;

/**
 * Companies are platform-level entities: only the Super Admin manages them.
 * A company's admin may change its settings and nothing else. Company staff
 * never reach the other routes at all, but the policy is the
 * hard backstop if a route/middleware mistake ever let them try.
 */
class CompanyPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isSuperAdmin();
    }

    public function view(User $user, Company $company): bool
    {
        return $user->isSuperAdmin();
    }

    public function create(User $user): bool
    {
        return $user->isSuperAdmin();
    }

    public function update(User $user, Company $company): bool
    {
        return $user->isSuperAdmin();
    }

    /** Contact details and standard terms only: see UpdateCompanySettingsRequest. */
    public function updateSettings(User $user, Company $company): bool
    {
        return $user->isCompanyAdmin() && $user->company_id === $company->id;
    }

    public function delete(User $user, Company $company): bool
    {
        return $user->isSuperAdmin();
    }
}
