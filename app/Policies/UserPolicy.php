<?php

namespace App\Policies;

use App\Admin\PermissionGrants;
use App\Models\User;

class UserPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('users.manage');
    }

    public function view(User $user, User $model): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function update(User $user, User $model): bool
    {
        return $this->viewAny($user) && PermissionGrants::canManageUser($user, $model);
    }

    public function delete(User $user, User $model): bool
    {
        if (! $this->update($user, $model)) {
            return false;
        }

        if ($user->is($model)) {
            return false;
        }

        if (User::isLastActiveAdmin($model)) {
            return false;
        }

        return true;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
