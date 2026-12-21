<?php

namespace App\Policies;

use App\Admin\PermissionGrants;
use App\Models\Role;
use App\Models\User;

class RolePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('roles.manage');
    }

    public function view(User $user, Role $role): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function update(User $user, Role $role): bool
    {
        return $this->viewAny($user) && PermissionGrants::canManageRole($user, $role);
    }

    /** System roles are never deleted; roles still assigned are refused with a notification at delete time. */
    public function delete(User $user, Role $role): bool
    {
        return ! $role->is_system && $this->update($user, $role);
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
