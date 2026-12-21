<?php

namespace App\Admin\Security;

use App\Models\AccountActivity;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Ends a user's sessions whatever the session driver: sessions that signed in before
 * `users.sessions_invalidated_at` are logged out on their next request (AppServiceProvider),
 * the remember-me token is rotated, and rows of the database session driver are deleted.
 */
final class UserSessions
{
    /** Session key holding the UNIX time at which the session signed in. */
    public const AUTHENTICATED_AT = 'auth.authenticated_at';

    /** An administrator ends every session of another account. */
    public static function revokeAll(User $user, ?User $actor): void
    {
        DB::transaction(function () use ($user, $actor): void {
            $user->forceFill([
                'sessions_invalidated_at' => now(),
                'remember_token' => Str::random(60),
            ])->save();

            static::deleteStoredSessions($user);

            AccountActivity::record($user, 'sessions_revoked', $actor, null, null);
        });
    }

    /** The signed-in user ends their sessions on other devices after confirming their password. */
    public static function revokeOthers(User $user, string $password): void
    {
        // Rehashes the password, which AuthenticateSession compares on every request.
        Auth::logoutOtherDevices($password);

        $user->forceFill(['sessions_invalidated_at' => now()])->save();
        session()->put(self::AUTHENTICATED_AT, now()->getTimestamp());

        self::deleteStoredSessions($user, except: session()->getId());

        AccountActivity::recordOwn($user, 'logout_others');
    }

    private static function deleteStoredSessions(User $user, ?string $except = null): void
    {
        if (config('session.driver') !== 'database') {
            return;
        }

        DB::connection(config('session.connection'))
            ->table(config('session.table', 'sessions'))
            ->where('user_id', $user->getKey())
            ->when($except !== null, fn ($query) => $query->where('id', '!=', $except))
            ->delete();
    }
}
