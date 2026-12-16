@extends('store.subpage')

@include('store.detail-styles')

@section('subpage')
    @php
        $catalogUrl = route('categories.show', $category->slug);
        $crumbs = ['Phụ tùng' => route('products.index')];
        if ($parent = $category->parent) {
            $crumbs[$parent->name] = route('categories.show', $parent->slug);
        }
        $search = $term === '' ? [] : ['q' => $term];
    @endphp

    <x-store.breadcrumbs :links="$crumbs" :current="$category->name" />

    <div class="category-detail-hero">
        <div class="category-detail-intro detail-enter">
            <p class="detail-eyebrow">Danh mục phụ tùng</p>
            <h1>{{ $category->name }}</h1>
            @if ($term === '' && $categoryDescription)
                <div class="editorial-content category-description">{!! $categoryDescription !!}</div>
            @endif
            <form class="category-detail-search" action="{{ $catalogUrl }}" method="get" role="search" aria-label="Tìm trong danh mục">
                <input name="q" type="search" maxlength="100" value="{{ $term }}" aria-label="Tìm trong danh mục"
                    placeholder="Tên, mã hoặc model xe">
                <button class="sub-button" type="submit">Tìm kiếm</button>
            </form>
        </div>
        @if ($category->image_url)
            <img class="category-detail-image" src="{{ $category->image_url }}" alt="" fetchpriority="high">
        @elseif ($category->icon && $category->icon !== 'none')
            <div class="category-detail-icon" aria-hidden="true"><x-menu-icon :name="$category->icon" /></div>
        @endif
    </div>

    @if ($childCategories->isNotEmpty())
        <div class="category-detail-groups" role="navigation" aria-label="Danh mục con">
            @foreach ($childCategories as $child)
                <a href="{{ route('categories.show', ['category' => $child->slug] + $search) }}">
                    <x-menu-label :icon="$child->icon" :image="$child->image_url">{{ $child->name }}</x-menu-label>
                    <span aria-hidden="true">↗</span>
                </a>
            @endforeach
        </div>
    @endif

    <div @class(['sub-catalog category-detail-catalog', 'has-directory-sidebar' => $storeMenus['directory']['placement'] !== 'dropdown'])>
        @if ($storeMenus['directory']['placement'] !== 'dropdown')
            @include('store.categories')
        @endif
        <section class="sub-results" id="parts" aria-labelledby="category-results">
            <div class="category-detail-results">
                <h2 id="category-results">{{ $term === '' ? 'Phụ tùng trong danh mục' : 'Kết quả tìm kiếm' }}</h2>
                <p><strong>{{ number_format($products->total(), 0, ',', '.') }}</strong> phụ tùng @if ($term !== '') cho <strong>“{{ $term }}”</strong>@endif</p>
                @if ($term !== '')<a class="sub-link" href="{{ $catalogUrl }}">Xóa tìm kiếm <span aria-hidden="true">×</span></a>@endif
            </div>
            @if ($products->isNotEmpty())
                <div class="sub-product-grid {{ $products->count() === 1 ? 'sub-product-grid-single' : '' }}">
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
@endsection
