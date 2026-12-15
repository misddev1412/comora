@extends('store.subpage')

@section('subpage')
@php
    $catalogUrl = $category ? route('categories.show', $category->slug) : route('products.index');
    $pageTitle = $term === '' ? $heading : 'Kết quả tìm kiếm';
    $crumbs = $category ? ['Phụ tùng' => route('products.index')] : [];
    if ($term !== '') {
        $crumbs[$heading] = $catalogUrl;
    }
@endphp
<x-store.breadcrumbs :links="$crumbs" :current="$pageTitle" />
<x-store.page-heading :title="$pageTitle" :icon="$term === '' ? $category?->icon : null"
    :image="$term === '' ? $category?->image_url : null" />
@if ($term === '' && $categoryDescription)
    <div class="editorial-content category-description">{!! $categoryDescription !!}</div>
@endif

<div @class(['sub-catalog', 'has-directory-sidebar' => $storeMenus['directory']['placement'] !== 'dropdown'])>
    @if ($storeMenus['directory']['placement'] !== 'dropdown')
        @include('store.categories')
    @endif
    <section class="sub-results" aria-label="Danh sách phụ tùng">
        <div class="sub-results-bar">
            <p><strong>{{ number_format($products->total(), 0, ',', '.') }}</strong> phụ tùng @if ($term !== '') cho <strong>“{{ $term }}”</strong>@endif</p>
            @if ($term !== '')<a href="{{ $catalogUrl }}">Xóa tìm kiếm <span aria-hidden="true">×</span></a>@endif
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
