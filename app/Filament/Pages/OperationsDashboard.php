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
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class OperationsDashboard extends Dashboard
{
    private const TIMEZONE = 'Asia/Ho_Chi_Minh';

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
                ->authorize('dashboard.view'),
        ];
    }

    protected function getViewData(): array
    {
        if (Gate::denies('dashboard.view')) {
            return [];
        }

        $today = CarbonImmutable::today(self::TIMEZONE);
        $firstDay = $today->subDays(29);
        $byDay = $this->countByDay($firstDay, $today);
        $quotesByDay = $byDay['quotes'] ?? [];
        $ordersByDay = $byDay['orders'] ?? [];
        $trendDays = [];
        $maxTrend = 1;

        for ($day = $firstDay; $day <= $today; $day = $day->addDay()) {
            $date = $day->toDateString();
            $quoteTotal = $quotesByDay[$date] ?? 0;
            $orderTotal = $ordersByDay[$date] ?? 0;
            $maxTrend = max($maxTrend, $quoteTotal, $orderTotal);
            $trendDays[] = ['label' => $day->format('d/m'), 'quotes' => $quoteTotal, 'orders' => $orderTotal];
        }

        $metrics = $this->metrics();
        $outOfStockProducts = Product::outOfStock()->latest('updated_at')->limit(5)->get();
        $recentProducts = Product::latest('id')->limit(5)->get();
        // One category query for both product lists.
        (new EloquentCollection([...$outOfStockProducts, ...$recentProducts]))->load('category');

        return [
            'newQuotes' => $metrics['new_quotes'],
            'quoteCount' => $metrics['quote_count'],
            'pendingOrders' => $metrics['pending_orders'],
            'orderCount' => $metrics['order_count'],
            'paidRevenue' => $metrics['paid_revenue'],
            'publishedParts' => $metrics['published_parts'],
            'draftParts' => $metrics['draft_parts'],
            'outOfStockCount' => $metrics['out_of_stock_count'],
            'publishedArticles' => $metrics['published_articles'],
            'trendDays' => $trendDays,
            'maxTrend' => $maxTrend,
            'visits' => app(VisitStatistics::class)->counts(),
            'quotes' => QuoteRequest::latest('id')->limit(6)->get([
                'id', 'reference', 'customer_name', 'topic', 'status', 'created_at',
            ]),
            'recentOrders' => Order::latest('ordered_at')->limit(5)->get([
                'id', 'number', 'customer_name', 'status', 'payment_status', 'total_vnd', 'ordered_at',
            ]),
            'outOfStockProducts' => $outOfStockProducts,
            'recentProducts' => $recentProducts,
            'quotesUrl' => QuoteRequestResource::getUrl(),
            'ordersUrl' => OrderResource::getUrl(),
            'pendingOrdersUrl' => OrderResource::getUrl(parameters: ['filters' => ['status' => ['value' => 'pending']]]),
            'productsUrl' => ProductResource::getUrl(),
            'outOfStockUrl' => ProductResource::getUrl(parameters: ['tab' => 'out_of_stock']),
            'articlesUrl' => ArticleResource::getUrl(),
        ];
    }

    /**
     * Every headline figure in one round trip.
     *
     * @return array<string, int|float>
     */
    private function metrics(): array
    {
        $count = fn (Builder $query): QueryBuilder => $query->toBase()->selectRaw('COUNT(*)');
        $row = DB::query()
            ->selectSub(Order::query()->toBase()->selectRaw("COALESCE(SUM(paid_vnd) FILTER (WHERE payment_status IN ('paid', 'partially_paid') AND status NOT IN ('cancelled', 'refunded')), 0)"), 'paid_revenue')
            ->selectSub(Order::query()->toBase()->selectRaw("COUNT(*) FILTER (WHERE status = 'pending')"), 'pending_orders')
            ->selectSub($count(Order::query()), 'order_count')
            ->selectSub(QuoteRequest::query()->toBase()->selectRaw("COUNT(*) FILTER (WHERE status = 'new')"), 'new_quotes')
            ->selectSub($count(QuoteRequest::query()), 'quote_count')
            ->selectSub(Product::query()->toBase()->selectRaw('COUNT(*) FILTER (WHERE is_published = true)'), 'published_parts')
            ->selectSub(Product::query()->toBase()->selectRaw('COUNT(*) FILTER (WHERE is_published = false)'), 'draft_parts')
            ->selectSub($count(Product::outOfStock()), 'out_of_stock_count')
            ->selectSub($count(Article::published()), 'published_articles')
            ->first();

        return [
            'paid_revenue' => (float) $row->paid_revenue,
            ...array_map(intval(...), array_diff_key((array) $row, ['paid_revenue' => true])),
        ];
    }

    /** @return array{quotes?: array<string, int>, orders?: array<string, int>} Daily counts in local time, from one query. */
    private function countByDay(CarbonImmutable $firstDay, CarbonImmutable $today): array
    {
        $series = fn (Builder $query, string $name, string $column): QueryBuilder => $query->toBase()
            ->where($column, '>=', $firstDay->utc())
            ->where($column, '<', $today->addDay()->utc())
            ->selectRaw("CAST(? AS text) AS series, CAST(timezone(?, {$column} AT TIME ZONE 'UTC') AS date) AS local_day, COUNT(*) AS total", [$name, self::TIMEZONE])
            ->groupBy('local_day');

        return $series(QuoteRequest::query(), 'quotes', 'created_at')
            ->unionAll($series(Order::query(), 'orders', 'ordered_at'))
            ->get()
            ->groupBy('series')
            ->map(fn ($rows) => $rows->pluck('total', 'local_day')->map(fn ($total): int => (int) $total)->all())
            ->all();
    }
}
