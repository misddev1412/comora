<?php

namespace App\Observers;

use App\Models\User;
use App\Notifications\AccountChanged;
use App\Notifications\AccountCreated;
use App\Notifications\AdminNotifier;
use App\Notifications\NotificationPreferences;
use Illuminate\Support\Facades\Auth;

class UserObserver
{
    public function created(User $user): void
    {
        NotificationPreferences::applyNewUserDefaults($user);

        $actor = Auth::user();
        $userId = $user->getKey();
        $actorId = $actor?->getAuthIdentifier();
        $actorName = $actor?->name;

        // The role is final once the transaction that created the account commits.
        AdminNotifier::afterCommit(function () use ($userId, $actorId, $actorName): void {
            if ($user = User::find($userId)) {
                AdminNotifier::toPermissionHolders(
                    new AccountCreated($user->id, (string) $user->name, (string) $user->email, $user->adminRoleLabel(), $actorName),
                    $actorId,
                    $user->id,
                );
            }
        });
    }

    public function updated(User $user): void
    {
        $actor = Auth::user();
        // People are not notified about changes they make to their own account.
        if ($actor !== null && $actor->getAuthIdentifier() === $user->getKey()) {
            return;
        }

        $actorName = $actor?->name;
        $notifications = [];

        if ($user->wasChanged(['is_admin', 'staff_role'])) {
            $before = $user->getOriginal('is_admin') ? 'admin' : ($user->getOriginal('staff_role') ?? 'none');
            $after = $user->adminRole();
            if ($before !== $after) {
                $notifications[] = new AccountChanged(AccountChanged::ROLE_CHANGED, $actorName, User::roleLabel($before), User::roleLabel($after));
            }
        }

        if ($user->wasChanged('is_active') && $user->getOriginal('is_active') !== $user->is_active) {
            $notifications[] = new AccountChanged($user->is_active ? AccountChanged::REACTIVATED : AccountChanged::DEACTIVATED, $actorName);
        }

        // Only password resets by someone else; rehashing at sign-in has no actor.
        if ($actor !== null && $user->wasChanged('password')) {
            $notifications[] = new AccountChanged(AccountChanged::PASSWORD_CHANGED, $actorName);
        }

        if ($notifications === []) {
            return;
        }

        $userId = $user->getKey();
        AdminNotifier::afterCommit(function () use ($userId, $notifications): void {
            $user = User::find($userId);
            foreach ($user === null ? [] : $notifications as $notification) {
                // A locked account still learns why it was locked (by email, or in the panel once reopened).
                AdminNotifier::send($user, $notification, includeInactive: $notification->change === AccountChanged::DEACTIVATED);
            }
        });
    }
}
