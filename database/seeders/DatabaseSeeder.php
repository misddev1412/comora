<?php

namespace Database\Seeders;

use App\Admin\Permissions;
use App\Models\Role;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->ensureSystemRoles();
    }

    /** Create missing built-in roles; existing ones keep their (possibly edited) name and permissions. */
    private function ensureSystemRoles(): void
    {
        foreach (Permissions::SYSTEM_ROLES as $key => $definition) {
            $role = Role::query()->firstOrNew(['key' => $key]);

            if (! $role->exists) {
                $role->fill(['name' => $definition['name'], 'permissions' => $definition['permissions']]);
            }

            $role->is_system = true;
            $role->save();
        }
    }
}
