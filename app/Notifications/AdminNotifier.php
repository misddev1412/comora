<?php

namespace App\Notifications;

use App\Models\User;
use Closure;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Throwable;

/**
 * Picks recipients for admin notifications and sends them once the current
 * database transaction commits, so rolled-back work never notifies anyone.
 */
final class AdminNotifier
{
    /** Run the callback after the current transaction commits, or now when none is open. */
    public static function afterCommit(Closure $callback): void
    {
        DB::afterCommit(function () use ($callback): void {
            try {
                $callback();
            } catch (Throwable $exception) {
                // A failed notification must not fail the action that was already saved.
                report($exception);
            }
        });
    }

    /** Notify active holders of the type's permission, except the users listed. */
    public static function toPermissionHolders(AdminNotification $notification, ?int ...$except): void
    {
        $permission = NotificationPreferences::permission($notification::type());
        $except = array_values(array_filter($except, fn (?int $id): bool => $id !== null));

        $users = User::query()
            ->when($permission !== null, fn ($query) => $query->withPermission($permission))
            ->where('is_active', true)
            ->when($except !== [], fn ($query) => $query->whereKeyNot($except))
            ->with('role')
            ->orderBy('id')
            ->get();

        self::send($users, $notification);
    }

    /**
     * @param  iterable<User>|User  $users
     * @param  bool  $includeInactive  For notices about the account itself, such as its deactivation.
     */
    public static function send(iterable|User $users, AdminNotification $notification, bool $includeInactive = false): void
    {
        $recipients = Collection::wrap($users instanceof User ? [$users] : $users)
            ->filter(fn (User $user): bool => ($includeInactive || $user->is_active !== false)
                && NotificationPreferences::isEligible($user, $notification::type())
                && NotificationPreferences::channels($user, $notification::type()) !== [])
            ->values();

        if ($recipients->isNotEmpty()) {
            Notification::send($recipients, $notification);
        }
    }
}
