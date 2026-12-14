<div class="wrap catalog-panel" @include('store.home-sections.attributes')>
    <div class="intro">
        <h2><x-store.home-text :$homeLayout :$section field="title" default="Phụ tùng nổi bật" :preview="$homePreview" /></h2>
        <a class="text-link" href="{{ $homeLayout->value($section, 'browse-url', route('products.index')) }}" @include('store.home-sections.data-attributes', ['field' => 'browse-url', 'property' => 'href', 'default' => route('products.index')])><x-store.home-text :$homeLayout :$section field="browse" default="Xem tất cả" :preview="$homePreview" /> <span aria-hidden="true">↗</span></a>
    </div>
    <div class="catalog-layout">
        @include('store.categories')
        @include('store.grid')
    </div>
    @include('store.home-sections.category-product-groups', ['forklift' => false])
</div>
