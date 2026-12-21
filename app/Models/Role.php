<?php

namespace App\Models;

use App\Admin\Permissions;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['key', 'name', 'description', 'permissions'])]
class Role extends Model
{
    public function users(): HasMany
    {
        return $this->hasMany(User::class, 'staff_role', 'key');
    }

    public function grants(string $permission): bool
    {
        return in_array($permission, $this->permissions ?? [], true);
    }

    /** @param  list<string>  $permissions */
    public function setPermissionsAttribute(?array $permissions): void
    {
        $valid = array_values(array_intersect(Permissions::keys(), $permissions ?? []));
        $this->attributes['permissions'] = json_encode($valid);
    }

    /** @return array<string, string> key => name */
    public static function options(): array
    {
        return static::query()->orderBy('id')->pluck('name', 'key')->all();
    }

    protected function casts(): array
    {
        return [
            'permissions' => 'array',
            'is_system' => 'boolean',
        ];
    }
}
