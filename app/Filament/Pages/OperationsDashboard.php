<?php

namespace App\Filament\Pages;

use App\Filament\Resources\ArticleResource;
use App\Filament\Resources\OrderResource;
use App\Filament\Resources\ProductResource;
use App\Filament\Resources\QuoteRequestResource;
use App\Models\Article;
use App\Models\Order;
use App\Models\Product;
use App\Models\QuoteRequest;
use App\Storefront\VisitStatistics;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Pages\Dashboard;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Gate;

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
            Action::make('newProduct')
                ->label('Thêm sản phẩm')
                ->icon(Heroicon::OutlinedPlusCircle)
                ->url(ProductResource::getUrl('create'))
                ->authorize(fn (): bool => ProductResource::canCreate()),
            Action::make('quotes')
                ->label('Yêu cầu báo giá')
                ->icon(Heroicon::OutlinedInboxStack)
                ->color('gray')
                ->url(QuoteRequestResource::getUrl())
                ->authorize(fn (): bool => QuoteRequestResource::canViewAny()),
            Action::make('orders')
                ->label('Đơn hàng')
                ->icon(Heroicon::OutlinedShoppingBag)
                ->color('gray')
                ->url(OrderResource::getUrl()),
            Action::make('storefront')
                ->label('Mở cửa hàng')
                ->icon(Heroicon::OutlinedArrowUpRight)
                ->color('gray')
                ->outlined()
                ->url(config('app.storefront_url'), shouldOpenInNewTab: true)
                ->authorize('administer-panel'),
        ];
    }

    protected function getViewData(): array
    {
        if (Gate::denies('administer-panel')) {
            return [];
        }

        $now = CarbonImmutable::now('Asia/Ho_Chi_Minh');
        $trendDays = [];
        $maxTrend = 1;

        for ($offset = 6; $offset >= 0; $offset--) {
            $day = $now->subDays($offset);
            $start = $day->startOfDay()->utc();
            $end = $day->endOfDay()->utc();

            $quoteTotal = QuoteRequest::whereBetween('created_at', [$start, $end])->count();
            $orderTotal = Order::whereBetween('ordered_at', [$start, $end])->count();
            $maxTrend = max($maxTrend, $quoteTotal, $orderTotal);

            $trendDays[] = [
                'label' => $day->format('d/m'),
                'quotes' => $quoteTotal,
                'orders' => $orderTotal,
            ];
        }

        $paidRevenue = (float) Order::whereIn('payment_status', ['paid', 'partially_paid'])
            ->whereNotIn('status', ['cancelled', 'refunded'])
            ->sum('paid_vnd');

        return [
            'newQuotes' => QuoteRequest::where('status', 'new')->count(),
            'quoteCount' => QuoteRequest::count(),
            'pendingOrders' => Order::where('status', 'pending')->count(),
            'orderCount' => Order::count(),
            'paidRevenue' => $paidRevenue,
            'publishedParts' => Product::published()->count(),
            'draftParts' => Product::where('is_published', false)->count(),
            'outOfStockCount' => Product::outOfStock()->count(),
            'publishedArticles' => Article::published()->count(),
            'trendDays' => $trendDays,
            'maxTrend' => $maxTrend,
            'visits' => app(VisitStatistics::class)->counts(),
            'quotes' => QuoteRequest::latest('id')->limit(6)->get([
                'id', 'reference', 'customer_name', 'topic', 'status', 'created_at',
            ]),
            'recentOrders' => Order::latest('ordered_at')->limit(5)->get([
                'id', 'number', 'customer_name', 'status', 'payment_status', 'total_vnd', 'ordered_at',
            ]),
            'outOfStockProducts' => Product::with('category')
                ->outOfStock()
                ->latest('updated_at')
                ->limit(5)
                ->get(),
            'recentProducts' => Product::with('category')->latest('id')->limit(5)->get(),
            'quotesUrl' => QuoteRequestResource::getUrl(),
            'ordersUrl' => OrderResource::getUrl(),
            'pendingOrdersUrl' => OrderResource::getUrl(parameters: ['filters' => ['status' => ['value' => 'pending']]]),
            'productsUrl' => ProductResource::getUrl(),
            'outOfStockUrl' => ProductResource::getUrl(parameters: ['tab' => 'out_of_stock']),
            'articlesUrl' => ArticleResource::getUrl(),
        ];
    }
}
