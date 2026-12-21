<?php

namespace App\Policies;

use App\Models\User;

/** Grants every resource ability to holders of a single permission (see App\Admin\Permissions). */
abstract class AdministratorResourcePolicy
{
    protected string $permission;

    public function viewAny(User $user): bool
    {
        return $user->hasPermission($this->permission);
    }

    public function view(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function update(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function delete(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function deleteAny(User $user): bool
    {
        return $this->viewAny($user);
    }
}
