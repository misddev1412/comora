<?php

namespace App\Policies;

use App\Models\User;

class QuoteRequestPolicy extends AdministratorResourcePolicy
{
    protected string $permission = 'quotes.manage';

    /** Quote requests come from the storefront; manual creation is reserved for holders of quotes.delete. */
    public function create(User $user): bool
    {
        return $user->hasPermission('quotes.delete');
    }

    public function delete(User $user): bool
    {
        return $user->hasPermission('quotes.delete');
    }

    public function deleteAny(User $user): bool
    {
        return $this->delete($user);
    }
}
