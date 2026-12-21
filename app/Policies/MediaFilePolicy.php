<?php

namespace App\Policies;

use App\Models\MediaFile;
use App\Models\User;

class MediaFilePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('media.manage');
    }

    public function view(User $user, MediaFile $file): bool
    {
        return $this->viewAny($user) && $file->user_id === $user->id;
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function delete(User $user, MediaFile $file): bool
    {
        return $this->viewAny($user) && $file->user_id === $user->id;
    }
}
