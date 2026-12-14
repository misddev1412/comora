<div class="wrap" @if ($homePreview) data-home-block="{{ $section }}" @endif>
<div class=layout @include('store.home-sections.attributes', ['root' => false])>
@php($homeCategoriesBySlug = $homeCategories->flatMap(fn ($category) => $category->children->prepend($category))->keyBy('slug'))
@include('store.themes.forklift.sidebar')
<div class=content>
<section id="{{ $homeLayout->elementId($section, 'parts') }}" data-home-element="parts">
<div class=row>
<h2><x-store.home-text :$homeLayout :$section field="title" default="Phụ tùng xe nâng" :preview="$homePreview" /></h2>
<button onclick="showAll()" data-i="arrow"><x-store.home-text :$homeLayout :$section field="browse" default="Xem tất cả" :preview="$homePreview" /></button>
</div>
<div id="{{ $homeLayout->elementId($section, 'tabs') }}" data-home-element="tabs">
<button class="active" onclick="selectCat(0, this)">Tất cả</button>
<button class="" onclick="selectCat(1, this)">Động cơ</button>
<button class="" onclick="selectCat(2, this)">Thủy lực</button>
<button class="" onclick="selectCat(3, this)">Điện xe nâng</button>
<button class="" onclick="selectCat(4, this)">Truyền động</button>
<button class="" onclick="selectCat(5, this)">Bảo trì</button>
<button class="" onclick="selectCat(6, this)">Phụ kiện &amp; lái</button>
</div>
<div id="{{ $homeLayout->elementId($section, 'grid') }}" data-home-element="grid" class=grid>
@forelse ($demoProducts->take(8) as $entry)
    @include('store.themes.forklift.card', ['entry' => $entry])
@empty
    <div style="grid-column:1/-1">
<p>Chưa có phụ tùng.</p>
<a class=cta href="{{ $homePreview ? '#contact' : ($homeLayout->anchor('contact', 'contact') ?? route('quote.show').'#yeu-cau') }}">Nhờ MGA tra mã</a>
</div>
@endforelse
</div>
</section>
<section class="promotion">
<div>
<label><x-store.home-text :$homeLayout :$section field="promotion-label" default="MGA FORKLIFT" :preview="$homePreview" /></label>
<h2><x-store.home-text :$homeLayout :$section field="promotion-title" default="Khuyến mãi phụ tùng xe nâng" :preview="$homePreview" /></h2>
</div>
<a class=cta href="{{ $homeLayout->value($section, 'promotion-url', 'https://phutungxenangvn.net/products?filter=sale') }}" @include('store.home-sections.data-attributes', ['field' => 'promotion-url', 'property' => 'href', 'default' => 'https://phutungxenangvn.net/products?filter=sale'])><x-store.home-text :$homeLayout :$section field="promotion-action" default="Xem khuyến mãi" :preview="$homePreview" /> <i data-i="arrow">
</i>
</a>
</section>
<div id="{{ $homeLayout->elementId($section, 'more') }}" data-home-element="more">
@foreach (config('forklift.sections') as [$sectionTitle, $icon, $ids, $categorySlug])
    @php($categoryRecord = $homeCategoriesBySlug->get($categorySlug))
    <section>
        <div class=row>
            <h2>
<span class=sectionName>{{ $categoryRecord?->name ?? $sectionTitle }}</span>
</h2>
            <a href="{{ $categoryUrls[$categorySlug] ?? route('products.index') }}"
                @if ($homePreview && $categoryRecord) data-home-record="categories" data-record-id="{{ $categoryRecord->id }}" @endif>Xem thêm <i data-i="arrow">
</i>
</a>
        </div>
        <div class=grid>
            @foreach (collect($ids)->map(fn ($id) => $demoProducts->firstWhere('id', $id))->filter() as $entry)
                @include('store.themes.forklift.card', ['entry' => $entry])
            @endforeach
        </div>
    </section>
@endforeach
</div>
</div>
</div>
</div>
