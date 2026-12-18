<?php

namespace App\Policies;

use App\Models\User;

class OrderPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasAdminRole(...array_keys(User::STAFF_ROLES));
    }

    public function view(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $user->hasAdminRole('sales');
    }

    public function update(User $user): bool
    {
        return $user->hasAdminRole('sales');
    }

    public function fulfill(User $user): bool
    {
        return $user->hasAdminRole('warehouse');
    }

    public function recordPayment(User $user): bool
    {
        return $user->hasAdminRole('accounting');
    }

    public function viewHistory(User $user): bool
    {
        return $user->hasAdminRole('accounting');
    }

    public function viewDeliveryHistory(User $user): bool
    {
        return $user->hasAdminRole('sales', 'warehouse');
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
