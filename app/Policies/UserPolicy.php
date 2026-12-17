<?php

namespace App\Policies;

use App\Models\User;

class UserPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_admin === true;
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
        return $this->viewAny($user);
    }

    public function delete(User $user, User $model): bool
    {
        if (! $this->viewAny($user)) {
            return false;
        }

        if ($user->is($model)) {
            return false;
        }

        if ($model->is_admin === true && User::where('is_admin', true)->whereKeyNot($model->getKey())->doesntExist()) {
            return false;
        }

        return true;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
