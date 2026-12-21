<?php

namespace App\Providers;

use App\Models\OrderActivity;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\QuoteRequest;
use App\Models\User;
use App\Observers\OrderActivityObserver;
use App\Observers\QuoteRequestObserver;
use App\Observers\StockObserver;
use App\Observers\UserObserver;
use Illuminate\Support\ServiceProvider;

/** Sends admin notifications for quotes, orders, stock and accounts on both surfaces. */
class NotificationServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        QuoteRequest::observe(QuoteRequestObserver::class);
        OrderActivity::observe(OrderActivityObserver::class);
        Product::observe(StockObserver::class);
        ProductVariant::observe(StockObserver::class);
        User::observe(UserObserver::class);
    }
}
