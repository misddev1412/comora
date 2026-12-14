<?php

use App\Http\Controllers\MediaImagePreviewController;
use App\Http\Controllers\StorefrontLiveEditorController;
use App\Http\Controllers\StorefrontMediaController;
use Illuminate\Support\Facades\Route;

// Supply named storefront URLs for the shared preview templates.
Route::prefix('_storefront-preview-links')->group(__DIR__.'/storefront.php');

Route::prefix('live-edit-storefront')->name('admin.storefront-live.')->controller(StorefrontLiveEditorController::class)->group(function () {
    Route::get('/', 'show')->name('show');
    Route::get('/preview', 'preview')->name('preview');
    Route::get('/categories', 'categories')->name('categories');
    Route::get('/link-targets/{type}', 'linkTargets')->where('type', 'product|article')->name('link-targets');
    Route::get('/categories/{category}/preview', 'categoryPreview')->whereNumber('category')->name('category-preview');
    Route::put('/', 'publish')->name('publish');
});

Route::prefix('live-edit-storefront/media')->name('admin.storefront-live.media.')
    ->controller(StorefrontMediaController::class)->where(['type' => 'image|video'])->group(function () {
        Route::get('/{type}', 'index')->name('index');
        Route::post('/{type}', 'store')->middleware('throttle:20,1')->name('store');
    });

Route::match(['get', 'post'], '/storefront-theme-preview/{theme}', [StorefrontLiveEditorController::class, 'themePreview'])
    ->name('admin.storefront-theme.preview');

Route::get('/media/{mediaFile}/preview', MediaImagePreviewController::class)->name('admin.media.preview');

Route::get('/robots.txt', fn () => response("User-agent: *\nDisallow: /\n")
    ->header('Content-Type', 'text/plain; charset=UTF-8'));
