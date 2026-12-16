<div @class(['sub-catalog category-detail-catalog', 'has-directory-sidebar' => $storeMenus['directory']['placement'] !== 'dropdown'])>
    @if ($storeMenus['directory']['placement'] !== 'dropdown')
        @include('store.categories')
    @endif
    <section class="sub-results" id="parts" aria-labelledby="catalog-results">
        <div class="category-detail-results">
            <h2 id="catalog-results">{{ $resultsTitle }}</h2>
            <p><strong>{{ number_format($products->total(), 0, ',', '.') }}</strong> phụ tùng @if ($term !== '') cho <strong>“{{ $term }}”</strong>@endif</p>
            @if ($term !== '')<a class="sub-link" href="{{ $catalogUrl }}">Xóa tìm kiếm <span aria-hidden="true">×</span></a>@endif
        </div>
        @if ($products->isNotEmpty())
            <div @class(['sub-product-grid', 'sub-product-grid-single' => $products->count() === 1])>
                @foreach ($products as $item)
                    <x-store.product-card :product="$item" />
                @endforeach
            </div>
            <x-store.pagination :paginator="$products" />
        @else
            <x-store.empty-state title="Chưa tìm thấy phụ tùng"
                description="Thử tìm theo mã phụ tùng, model xe hoặc tên danh mục."
                :url="route('quote.show').'#yeu-cau'" action="Nhờ MGA tra mã" />
        @endif
    </section>
</div>
