<?php

namespace App\Providers;

use App\Admin\AdminAppearance;
use App\Admin\Permissions;
use App\Admin\Security\UserSessions;
use App\Models\AccountActivity;
use App\Models\Article;
use App\Models\Brand;
use App\Models\Category;
use App\Models\ForkliftModel;
use App\Models\Product;
use App\Models\User;
use App\Policies\ArticlePolicy;
use App\Policies\CatalogPolicy;
use App\Providers\Filament\AdminPanelProvider;
use App\Storefront\Storefront;
use Illuminate\Auth\Events\Authenticated;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Auth\SessionGuard;
use Illuminate\Contracts\Auth\StatefulGuard;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->scoped(Storefront::class);
        $this->app->scoped(AdminAppearance::class);

        if (config('app.surface') === 'admin') {
            $this->app->register(AdminPanelProvider::class);
        }
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Gate::define('administer-panel', fn (User $user): bool => $user->is_admin === true);

        foreach (Permissions::keys() as $permission) {
            Gate::define($permission, fn (User $user): bool => $user->hasPermission($permission));
        }
        Gate::policy(Article::class, ArticlePolicy::class);

        foreach ([Product::class, Category::class, Brand::class, ForkliftModel::class] as $model) {
            Gate::policy($model, CatalogPolicy::class);
        }

        // At least 12 characters with upper and lower case letters and digits. The breached-password
        // lookup calls an external API, so it is skipped in local development and tests.
        Password::defaults(function (): Password {
            $rule = Password::min(12)->max(72)->mixedCase()->numbers();

            return $this->app->environment(['local', 'testing']) ? $rule : $rule->uncompromised();
        });

        Event::listen(Login::class, function (Login $event): void {
            if ($event->user instanceof User && $event->user->isActive()) {
                $event->user->newQuery()->whereKey($event->user->getKey())->toBase()->update(['last_login_at' => now()]);
                $event->user->last_login_at = now();
                $event->user->syncOriginalAttribute('last_login_at');

                $guard = Auth::guard($event->guard);
                if ($guard instanceof SessionGuard) {
                    $guard->getSession()->put(UserSessions::AUTHENTICATED_AT, now()->getTimestamp());
                }

                AccountActivity::recordOwn($event->user, 'login');
            }
        });

        Event::listen(Failed::class, function (Failed $event): void {
            $email = $event->credentials['email'] ?? null;

            AccountActivity::recordFailedLogin($event->user instanceof User ? $event->user : null, is_string($email) ? $email : null);
        });

        Event::listen(PasswordReset::class, function (PasswordReset $event): void {
            if ($event->user instanceof User) {
                AccountActivity::recordOwn($event->user, 'password_reset');
            }
        });

        // Deactivated accounts, and sessions an administrator ended ("Buộc đăng xuất"),
        // are logged out on the next request.
        Event::listen(Authenticated::class, function (Authenticated $event): void {
            $guard = Auth::guard($event->guard);

            if (! $event->user instanceof User || ! $guard instanceof StatefulGuard) {
                return;
            }

            $authenticatedAt = $guard instanceof SessionGuard
                ? (int) $guard->getSession()->get(UserSessions::AUTHENTICATED_AT, 0)
                : 0;

            if (! $event->user->isActive() || $event->user->sessionsInvalidatedAfter($authenticatedAt)) {
                $guard->logout();
            }
        });
    }
}
