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
            @include('store.catalog-search', ['searchLabel' => 'Tìm trong danh mục'])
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

    @include('store.catalog-results', ['resultsTitle' => $term === '' ? 'Phụ tùng trong danh mục' : 'Kết quả tìm kiếm'])
@endsection
