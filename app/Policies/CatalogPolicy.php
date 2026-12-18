<?php

namespace App\Policies;

use App\Models\User;

class CatalogPolicy extends AdministratorResourcePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasAdminRole('warehouse');
    }
}
