<?php

namespace App\Policies;

use App\Models\User;

class QuoteRequestPolicy extends AdministratorResourcePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasAdminRole('sales');
    }

    public function create(User $user): bool
    {
        return $user->is_admin === true;
    }

    public function delete(User $user): bool
    {
        return $user->is_admin === true;
    }

    public function deleteAny(User $user): bool
    {
        return $user->is_admin === true;
    }
}
