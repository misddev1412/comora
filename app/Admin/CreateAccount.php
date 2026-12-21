<?php

namespace App\Admin;

use App\Models\AccountActivity;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class CreateAccount
{
    public function create(array $attributes, bool $isAdmin, ?string $staffRole, ?User $actor, bool $isActive = true): User
    {
        return DB::transaction(function () use ($attributes, $isAdmin, $staffRole, $actor, $isActive): User {
            $user = new User($attributes);
            $user->is_admin = $isAdmin;
            $user->staff_role = $isAdmin ? null : $staffRole;
            $user->is_active = $isActive;
            $user->save();

            AccountActivity::record($user, 'created', $actor, null, $user->adminRole());

            return $user;
        });
    }
}
