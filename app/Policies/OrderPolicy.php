<?php

namespace App\Policies;

use App\Models\User;

class OrderPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('orders.view');
    }

    public function view(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $user->hasPermission('orders.manage');
    }

    public function update(User $user): bool
    {
        return $user->hasPermission('orders.manage');
    }

    public function fulfill(User $user): bool
    {
        return $user->hasPermission('orders.fulfill');
    }

    public function recordPayment(User $user): bool
    {
        return $user->hasPermission('orders.payments');
    }

    public function viewHistory(User $user): bool
    {
        return $user->hasPermission('orders.history');
    }

    public function viewDeliveryHistory(User $user): bool
    {
        return $user->hasPermission('orders.delivery_history');
    }

    public function delete(User $user): bool
    {
        return $user->hasPermission('orders.delete');
    }

    public function deleteAny(User $user): bool
    {
        return $this->delete($user);
    }
}
