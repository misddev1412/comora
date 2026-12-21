<?php

namespace App\Admin\Security;

use App\Models\User;
use Closure;
use Filament\Auth\MultiFactor\Http\Middleware\EnsureMultiFactorAuthenticationIsEnabled;
use Filament\Facades\Filament;
use Illuminate\Http\Request;

/**
 * Filament's "multi-factor authentication required" middleware, applied only to administrators
 * and only while config('admin-security.require_mfa_for_admins') is on.
 */
class RequireAdminMultiFactorAuthentication extends EnsureMultiFactorAuthenticationIsEnabled
{
    public static function applies(?User $user): bool
    {
        return (bool) config('admin-security.require_mfa_for_admins') && $user?->is_admin === true;
    }

    public function handle(Request $request, Closure $next): mixed
    {
        $user = Filament::auth()->user();

        if (! static::applies($user instanceof User ? $user : null)) {
            return $next($request);
        }

        return parent::handle($request, $next);
    }
}
