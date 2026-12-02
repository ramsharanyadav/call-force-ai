<?php

namespace App\Policies;

use App\Models\Organization;
use App\Models\User;

class OrganizationPolicy
{
    public function viewWalletBalance(User $user, Organization $organization): bool
    {
        return $user->can('organizations.view');
    }

    public function viewWalletLedger(User $user, Organization $organization): bool
    {
        return $user->can('finance.view');
    }
}
