@php
    use App\Filament\Resources\OrderResource;
    use App\Filament\Resources\ProductResource;
    use App\Filament\Resources\QuoteRequestResource;
    use App\Models\Order;
    use App\Models\QuoteRequest;
    use App\Storefront\Storefront;
    use Filament\Support\Icons\Heroicon;
@endphp

<x-filament-panels::page>
    @can('dashboard.view')
    <div class="operations">
        <div class="operations-metrics" aria-label="Số liệu vận hành">
            <a class="operations-metric operations-metric-priority" href="{{ $quotesUrl }}" wire:navigate>
                <span class="operations-metric-label"><x-filament::icon :icon="Heroicon::OutlinedInboxArrowDown" /> Báo giá mới</span>
                <strong>{{ number_format($newQuotes, 0, ',', '.') }}</strong>
                <span class="operations-metric-sub">Tổng {{ number_format($quoteCount, 0, ',', '.') }} yêu cầu</span>
            </a>

            <a class="operations-metric" href="{{ $pendingOrdersUrl }}" wire:navigate>
                <span class="operations-metric-label"><x-filament::icon :icon="Heroicon::OutlinedShoppingBag" /> Đơn chờ xác nhận</span>
                <strong>{{ number_format($pendingOrders, 0, ',', '.') }}</strong>
                <span class="operations-metric-sub">Tổng {{ number_format($orderCount, 0, ',', '.') }} đơn hàng</span>
            </a>

            <a class="operations-metric" href="{{ $ordersUrl }}" wire:navigate>
                <span class="operations-metric-label"><x-filament::icon :icon="Heroicon::OutlinedBanknotes" /> Doanh thu đã thu</span>
                <strong>{{ number_format($paidRevenue, 0, ',', '.') }} ₫</strong>
                <span class="operations-metric-sub">Đơn đã &amp; đang thanh toán</span>
            </a>

            <a class="operations-metric" href="{{ $productsUrl }}" wire:navigate>
                <span class="operations-metric-label"><x-filament::icon :icon="Heroicon::OutlinedCube" /> Sản phẩm đang bán</span>
                <strong>{{ number_format($publishedParts, 0, ',', '.') }}</strong>
                <span class="operations-metric-sub">{{ number_format($outOfStockCount, 0, ',', '.') }} hết hàng · {{ number_format($draftParts, 0, ',', '.') }} nháp</span>
            </a>

            <a class="operations-metric" href="{{ $articlesUrl }}" wire:navigate>
                <span class="operations-metric-label"><x-filament::icon :icon="Heroicon::OutlinedNewspaper" /> Bài viết đã đăng</span>
                <strong>{{ number_format($publishedArticles, 0, ',', '.') }}</strong>
                <span class="operations-metric-sub">Tin tức &amp; kỹ thuật</span>
            </a>
        </div>

        <section class="operations-section" aria-labelledby="operations-trend">
            <header class="operations-section-header">
                <h2 id="operations-trend">Xu hướng 30 ngày qua (Báo giá &amp; Đơn hàng)</h2>
                <div style="display:flex;gap:1rem;font-size:.8rem;color:var(--admin-muted);">
                    <span><strong style="color:var(--admin-accent);">■</strong> Báo giá</span>
                    <span><strong style="color:#0284c7;">■</strong> Đơn hàng</span>
                </div>
            </header>
            <div style="display:grid;grid-template-columns:repeat(30,minmax(0,1fr));gap:2px;align-items:end;padding:1rem 1.25rem;min-height:8rem;">
                @foreach ($trendDays as $day)
                    @php
                        $quotePct = max(4, (int) round(($day['quotes'] / $maxTrend) * 100));
                        $orderPct = max(4, (int) round(($day['orders'] / $maxTrend) * 100));
                    @endphp
                    <div style="display:flex;flex-direction:column;align-items:center;gap:.35rem;">
                        <div style="display:flex;align-items:flex-end;gap:1px;height:4.5rem;width:100%;justify-content:center;">
                            <span title="Báo giá: {{ $day['quotes'] }}" style="flex:0 1 14px;min-width:0;height:{{ $day['quotes'] > 0 ? $quotePct : 4 }}%;background:var(--admin-accent);border-radius:3px 3px 0 0;opacity:{{ $day['quotes'] > 0 ? 1 : .2 }};"></span>
                            <span title="Đơn hàng: {{ $day['orders'] }}" style="flex:0 1 14px;min-width:0;height:{{ $day['orders'] > 0 ? $orderPct : 4 }}%;background:#0284c7;border-radius:3px 3px 0 0;opacity:{{ $day['orders'] > 0 ? 1 : .2 }};"></span>
                        </div>
                        <span style="font-size:.75rem;color:var(--admin-muted);height:1rem;white-space:nowrap;">{{ $loop->remaining % 7 === 0 ? $day['label'] : '' }}</span>
                    </div>
                @endforeach
            </div>
        </section>

        <dl class="operations-metrics operations-visit-metrics" aria-label="Lượt truy cập">
            <div class="operations-metric">
                <dt><x-filament::icon :icon="Heroicon::OutlinedChartBar" /> Lượt truy cập 7 ngày</dt>
                <dd>{{ number_format($visits['weekly'], 0, ',', '.') }}</dd>
            </div>
            <div class="operations-metric">
                <dt><x-filament::icon :icon="Heroicon::OutlinedGlobeAlt" /> Tổng lượt truy cập</dt>
                <dd>{{ number_format($visits['total'], 0, ',', '.') }}</dd>
            </div>
            <div class="operations-metric">
                <dt><x-filament::icon :icon="Heroicon::OutlinedSignal" /> Hoạt động trong 5 phút</dt>
                <dd>{{ number_format($visits['online'], 0, ',', '.') }}</dd>
            </div>
        </dl>

        <div class="operations-columns">
            <section class="operations-section" aria-labelledby="recent-quotes">
                <header class="operations-section-header">
                    <h2 id="recent-quotes">Yêu cầu báo giá gần đây</h2>
                    <a href="{{ $quotesUrl }}" wire:navigate>
                        Xem tất cả <x-filament::icon :icon="Heroicon::OutlinedArrowRight" />
                    </a>
                </header>
                <div class="operations-table-wrap">
                    <table class="operations-table">
                        <thead>
                            <tr><th scope="col">Khách hàng</th><th scope="col">Trạng thái</th><th scope="col">Tiếp nhận</th></tr>
                        </thead>
                        <tbody>
                            @forelse ($quotes as $quote)
                                <tr>
                                    <td>
                                        <a href="{{ QuoteRequestResource::getUrl(parameters: ['search' => $quote->reference]) }}" wire:navigate>
                                            {{ $quote->customer_name }}
                                        </a>
                                        <span>{{ QuoteRequest::TOPICS[$quote->topic] ?? $quote->topic }}</span>
                                    </td>
                                    <td><span class="operation-status" data-status="{{ $quote->status }}">{{ QuoteRequest::STATUSES[$quote->status] ?? $quote->status }}</span></td>
                                    <td><time datetime="{{ $quote->created_at->toAtomString() }}">{{ $quote->created_at->timezone('Asia/Ho_Chi_Minh')->format('d/m · H:i') }}</time></td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="3" class="operations-empty">
                                        <x-filament::icon :icon="Heroicon::OutlinedInbox" />
                                        <strong>Chưa có yêu cầu báo giá</strong>
                                        <span>Yêu cầu từ cửa hàng sẽ xuất hiện tại đây.</span>
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </section>

            <section class="operations-section" aria-labelledby="recent-orders">
                <header class="operations-section-header">
                    <h2 id="recent-orders">Đơn hàng gần đây</h2>
                    <a href="{{ $ordersUrl }}" wire:navigate>
                        Xem tất cả <x-filament::icon :icon="Heroicon::OutlinedArrowRight" />
                    </a>
                </header>
                <div class="operations-table-wrap">
                    <table class="operations-table">
                        <thead>
                            <tr><th scope="col">Đơn hàng</th><th scope="col">Trạng thái</th><th scope="col">Tổng tiền</th></tr>
                        </thead>
                        <tbody>
                            @forelse ($recentOrders as $order)
                                <tr>
                                    <td>
                                        <a href="{{ OrderResource::getUrl(parameters: ['search' => $order->number]) }}" wire:navigate>
                                            {{ $order->number }}
                                        </a>
                                        <span>{{ $order->customer_name }}</span>
                                    </td>
                                    <td><span class="operation-status" data-status="{{ $order->status }}">{{ Order::STATUSES[$order->status] ?? $order->status }}</span></td>
                                    <td>{{ OrderResource::formatVnd($order->total_vnd) }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="3" class="operations-empty">
                                        <x-filament::icon :icon="Heroicon::OutlinedShoppingBag" />
                                        <strong>Chưa có đơn hàng</strong>
                                        <span>Đơn hàng mới tạo hoặc chuyển từ báo giá sẽ hiện tại đây.</span>
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </section>
        </div>

        <div class="operations-columns">
            <section class="operations-section" aria-labelledby="out-of-stock-parts">
                <header class="operations-section-header">
                    <h2 id="out-of-stock-parts">Cảnh báo hết hàng</h2>
                    <a href="{{ $outOfStockUrl }}" wire:navigate>
                        Quản lý kho <x-filament::icon :icon="Heroicon::OutlinedArrowRight" />
                    </a>
                </header>
                <ul class="operations-products">
                    @forelse ($outOfStockProducts as $product)
                        <li class="operations-media-row">
                            <a href="{{ ProductResource::getUrl('edit', ['record' => $product]) }}" wire:navigate>
                                <span class="operations-product-copy">
                                    <strong>{{ $product->name }}</strong>
                                    <span>{{ $product->sku ?: 'Chưa có SKU' }} · 0 trong kho</span>
                                </span>
                                <x-filament::icon :icon="Heroicon::OutlinedChevronRight" />
                            </a>
                        </li>
                    @empty
                        <li class="operations-empty">Chưa ghi nhận sản phẩm hết hàng.</li>
                    @endforelse
                </ul>
            </section>

            <section class="operations-section" aria-labelledby="recent-parts">
                <header class="operations-section-header">
                    <h2 id="recent-parts">Sản phẩm mới</h2>
                    <a href="{{ $productsUrl }}" wire:navigate>
                        Xem danh mục <x-filament::icon :icon="Heroicon::OutlinedArrowRight" />
                    </a>
                </header>
                <ul class="operations-products">
                    @forelse ($recentProducts as $product)
                        <li class="operations-media-row">
                            <button type="button" class="operations-product-image" data-media-preview
                                data-media-title="{{ $product->name }}" aria-label="Phóng to ảnh {{ $product->name }}">
                                <img src="{{ $product->imageUrl() ?? app(Storefront::class)->productFallbackUrl() }}" alt="" width="40" height="40" loading="lazy">
                            </button>
                            <a href="{{ ProductResource::getUrl('edit', ['record' => $product]) }}" wire:navigate>
                                <span class="operations-product-copy">
                                    <strong>{{ $product->name }}</strong>
                                    <span>{{ $product->category?->name ?? 'Chưa phân loại' }}</span>
                                </span>
                                <x-filament::icon :icon="Heroicon::OutlinedChevronRight" />
                            </a>
                        </li>
                    @empty
                        <li class="operations-empty">Chưa có sản phẩm.</li>
                    @endforelse
                </ul>
            </section>
        </div>
    </div>
    @else
        <p class="text-sm">{{ auth()->user()->adminRoleLabel() }}</p>
    @endcan
</x-filament-panels::page>
