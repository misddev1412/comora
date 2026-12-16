<?php

use App\Http\Controllers\CatalogController;
use App\Http\Controllers\OrderTrackingController;
use App\Http\Controllers\QuoteController;
use Illuminate\Support\Facades\Route;

Route::get('/', [CatalogController::class, 'home'])->name('home')->block();
Route::get('/phu-tung', [CatalogController::class, 'listing'])->name('products.index');
Route::get('/danh-muc/{category:slug}', [CatalogController::class, 'listing'])->name('categories.show');
Route::get('/san-pham/{slug}', [CatalogController::class, 'show'])->name('products.show');
Route::get('/tin-tuc', [CatalogController::class, 'articles'])->name('articles.index');
Route::get('/tin-tuc/{slug}', [CatalogController::class, 'article'])->name('articles.show');
Route::get('/tra-cuu-don-hang', [OrderTrackingController::class, 'show'])->name('orders.track');
Route::post('/tra-cuu-don-hang', [OrderTrackingController::class, 'lookup'])->middleware('throttle:5,1,order-tracking')->name('orders.lookup');
Route::get('/sitemap.xml', [CatalogController::class, 'sitemap'])->name('sitemap');
Route::get('/robots.txt', [CatalogController::class, 'robots']);

Route::prefix('gio-bao-gia')->name('quote.')->controller(QuoteController::class)->group(function () {
    Route::get('/', 'show')->name('show')->block();
    Route::post('/san-pham/{slug}', 'add')->name('add')->block();
    Route::patch('/dong/{product}/{variant?}', 'update')->whereNumber(['product', 'variant'])->name('update')->block();
    Route::post('/', 'submit')->middleware('throttle:5,1')->name('submit')->block();
});
