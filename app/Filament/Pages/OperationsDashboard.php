<?php

namespace App\Filament\Pages;

use App\Filament\Resources\ProductResource;
use App\Models\Product;
use App\Models\QuoteRequest;
use Filament\Actions\Action;
use Filament\Pages\Dashboard;
use Filament\Support\Icons\Heroicon;

class OperationsDashboard extends Dashboard
{
    protected static ?string $title = 'Tổng quan';

    protected string $view = 'filament.pages.operations-dashboard';

    public static function getNavigationItemActiveRoutePattern(): array
    {
        return [static::getRouteName(), AdminThemePreview::getRouteName()];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('catalog')->label('Quản lý sản phẩm')
                ->icon(Heroicon::OutlinedCube)->url(ProductResource::getUrl()),
            Action::make('storefront')->label('Mở cửa hàng')
                ->icon(Heroicon::OutlinedArrowUpRight)->color('gray')->outlined()
                ->url(config('app.storefront_url'), shouldOpenInNewTab: true),
        ];
    }

    protected function getViewData(): array
    {
        return [
            'newQuotes' => QuoteRequest::where('status', 'new')->count(),
            'quoteCount' => QuoteRequest::count(),
            'publishedParts' => Product::published()->count(),
            'draftParts' => Product::where('is_published', false)->count(),
            'quotes' => QuoteRequest::latest('id')->limit(6)->get([
                'id', 'reference', 'customer_name', 'topic', 'status', 'created_at',
            ]),
            'recentProducts' => Product::with('category')->latest('id')->limit(4)->get(),
        ];
    }
}
