<?php

namespace App\Providers;

use App\Admin\AdminAppearance;
use App\Models\Article;
use App\Models\Brand;
use App\Models\Category;
use App\Models\ForkliftModel;
use App\Models\Product;
use App\Models\User;
use App\Policies\AdministratorResourcePolicy;
use App\Policies\CatalogPolicy;
use App\Providers\Filament\AdminPanelProvider;
use App\Storefront\Storefront;
use Illuminate\Support\Facades\Gate;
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
        Gate::define('administer-panel', fn (User $user): bool => $user->is_admin === true);
        Gate::policy(Article::class, AdministratorResourcePolicy::class);

        foreach ([Product::class, Category::class, Brand::class, ForkliftModel::class] as $model) {
            Gate::policy($model, CatalogPolicy::class);
        }
    }
}
