<?php

namespace App\Providers;

use App\Admin\AdminAppearance;
use App\Providers\Filament\AdminPanelProvider;
use App\Storefront\Storefront;
use Illuminate\Support\ServiceProvider;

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
        //
    }
}
