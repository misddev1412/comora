@php
    $source = $item['source'];
    $browse = $source === 'browse';
    $promotion = $source === 'promotion';
    $category = $catalogCategories->get($source);
    $link = ($item['url'] ?? '') ?: ($category
        ? route('categories.show', $category->slug)
        : ($promotion ? 'https://phutungxenangvn.net/products?filter=sale' : route('products.index')));
    $caption = ($item['action'] ?? '') ?: ($promotion ? 'Xem khuyến mãi' : ($browse || $category ? 'Xem tất cả' : 'Xem thêm'));
    $heading = $item['title'];
@endphp
@if ($promotion)
    <section class="promotion" data-catalog-item>
        <div>
            <label data-item-text="eyebrow">{{ $item['eyebrow'] ?? '' }}</label>
            <h2 data-catalog-heading data-item-text="title">{{ $heading }}</h2>
        </div>
        <a class="cta" href="{{ $link }}" data-catalog-link><span>{{ $caption }}</span> <i data-i="arrow"></i></a>
    </section>
@else
    @php
        $entries = match ($source) {
            'browse' => $demoProducts->take(8),
            'latest', 'featured' => $catalogRows[$source] ?? collect(),
            default => ($catalogProducts->get($source) ?? collect())->map(app(\App\Storefront\ForkliftCatalog::class)->card(...)),
        };
    @endphp
    <section data-catalog-item @if ($browse) data-catalog-browse @endif
        @if ($category) data-category-group="{{ $category->slug }}" @if ($homePreview) data-category-id="{{ $category->id }}" data-category-url="{{ route('categories.show', $category->slug) }}" @endif @endif>
        <div class="row">
            <h2 data-catalog-heading><i data-i="{{ $browse ? 'box' : ($source === 'featured' ? 'star' : 'spark') }}" aria-hidden="true"></i><span class="sectionName" data-item-text="title">{{ $heading }}</span></h2>
            <span class="rule" aria-hidden="true"></span>
            <a href="{{ $link }}" data-catalog-link @if ($browse && blank($item['url'] ?? null)) data-catalog-group-urls="{{ json_encode($catalogGroupUrls, JSON_THROW_ON_ERROR) }}" @endif>
                <span>{{ $caption }}</span> <i data-i="arrow"></i>
            </a>
        </div>
        @if ($browse)
            <div data-home-element="tabs"></div>
        @endif
        <div class="grid" @if ($browse) data-home-element="grid" @endif>
            @forelse ($entries as $entry)
                @include('store.themes.forklift.card', ['entry' => $entry, 'quickPreview' => $browse])
            @empty
                <p class="catalog-empty">Chưa có phụ tùng.</p>
            @endforelse
        </div>
    </section>
@endif
