<?php

namespace App\Admin;

use App\Models\Role;
use App\Models\User;

/**
 * Escalation rules: a non-administrator can only grant, edit or assign what they hold themselves,
 * and never the account/access permissions in Permissions::ADMIN_ONLY.
 */
final class PermissionGrants
{
    /** @return list<string> */
    public static function grantable(?User $actor): array
    {
        if ($actor === null) {
            return [];
        }

        if ($actor->is_admin === true) {
            return Permissions::keys();
        }

        $held = $actor->role?->permissions ?? [];

        return array_values(array_diff(array_intersect(Permissions::keys(), $held), Permissions::ADMIN_ONLY));
    }

    /** @param  list<string>  $permissions */
    public static function canGrant(?User $actor, array $permissions): bool
    {
        return array_diff($permissions, self::grantable($actor)) === [];
    }

    /** May the actor edit or delete this role (it must not hold more than the actor may grant)? */
    public static function canManageRole(?User $actor, Role $role): bool
    {
        return self::canGrant($actor, $role->permissions ?? []);
    }

    public static function canAssignRole(?User $actor, ?string $roleKey): bool
    {
        if ($roleKey === null) {
            return $actor !== null;
        }

        $role = Role::query()->where('key', $roleKey)->first();

        return $role !== null && self::canManageRole($actor, $role);
    }

    /** @return array<string, string> key => name of roles the actor may assign */
    public static function assignableRoles(?User $actor): array
    {
        return Role::query()->orderBy('id')->get()
            ->filter(fn (Role $role): bool => self::canManageRole($actor, $role))
            ->pluck('name', 'key')
            ->all();
    }

    /** May the actor edit, (de)activate or delete this account? */
    public static function canManageUser(?User $actor, User $subject): bool
    {
        if ($actor === null) {
            return false;
        }

        if ($actor->is_admin === true) {
            return true;
        }

        if ($subject->is_admin === true) {
            return false;
        }

        return $subject->staff_role === null || self::canAssignRole($actor, $subject->staff_role);
    }
}
