<?php

namespace App\Policies;

use App\Models\Contact;
use App\Models\User;

/**
 * Company staff manage their own company's contacts. The company_id match
 * backs up CompanyScope and route binding. Contacts are never deleted, only
 * marked inactive, so the referrals they made keep their source.
 */
class ContactPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->company_id !== null;
    }

    public function view(User $user, Contact $contact): bool
    {
        return $user->company_id === $contact->company_id;
    }

    public function create(User $user): bool
    {
        return $user->company_id !== null;
    }

    public function update(User $user, Contact $contact): bool
    {
        return $user->company_id === $contact->company_id;
    }
}
