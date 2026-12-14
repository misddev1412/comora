@php
    use App\Filament\Pages\AdminThemeBuilder;
    use App\Filament\Resources\ProductResource;
    use App\Filament\Resources\QuoteRequestResource;
    use App\Models\QuoteRequest;
    use App\Storefront\Storefront;
    use Filament\Support\Icons\Heroicon;
@endphp

<x-filament-panels::page>
    <div class="operations">
        <dl class="operations-metrics" aria-label="Số liệu cửa hàng">
            <div class="operations-metric operations-metric-priority">
                <dt><x-filament::icon :icon="Heroicon::OutlinedInboxArrowDown" /> Chờ liên hệ</dt>
                <dd>{{ number_format($newQuotes, 0, ',', '.') }}</dd>
            </div>
            <div class="operations-metric">
                <dt><x-filament::icon :icon="Heroicon::OutlinedClipboardDocumentList" /> Tổng yêu cầu</dt>
                <dd>{{ number_format($quoteCount, 0, ',', '.') }}</dd>
            </div>
            <div class="operations-metric">
                <dt><x-filament::icon :icon="Heroicon::OutlinedCube" /> Sản phẩm đang hiện</dt>
                <dd>{{ number_format($publishedParts, 0, ',', '.') }}</dd>
            </div>
            <div class="operations-metric">
                <dt><x-filament::icon :icon="Heroicon::OutlinedDocument" /> Bản nháp</dt>
                <dd>{{ number_format($draftParts, 0, ',', '.') }}</dd>
            </div>
        </dl>

        <div class="operations-columns">
            <section class="operations-section" aria-labelledby="recent-quotes">
                <header class="operations-section-header">
                    <h2 id="recent-quotes">Yêu cầu gần đây</h2>
                    <a href="{{ QuoteRequestResource::getUrl() }}" wire:navigate>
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
                                    <td><span class="operation-status" data-status="{{ $quote->status }}">{{ QuoteRequest::STATUSES[$quote->status] }}</span></td>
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

            <section class="operations-section" aria-labelledby="recent-parts">
                <header class="operations-section-header">
                    <h2 id="recent-parts">Sản phẩm mới</h2>
                    <a href="{{ ProductResource::getUrl() }}" wire:navigate>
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
                            <a href="{{ ProductResource::getUrl(parameters: ['search' => $product->sku ?: $product->name]) }}" wire:navigate>
                                <span class="operations-product-copy">
                                    <strong>{{ $product->name }}</strong>
                                    <span>{{ $product->category->name }}</span>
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

        <a class="operations-theme-link" href="{{ AdminThemeBuilder::getUrl() }}" wire:navigate>
            <x-filament::icon :icon="Heroicon::OutlinedSwatch" />
            Giao diện đang dùng
            <strong>{{ app(\App\Admin\AdminAppearance::class)->label() }}</strong>
            <x-filament::icon :icon="Heroicon::OutlinedArrowRight" />
        </a>
    </div>
</x-filament-panels::page>
