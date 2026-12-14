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

<div class="layout mga-listing">
    @include('store.themes.forklift.sidebar')
    <section class="content" id="parts" aria-label="Danh sách phụ tùng">
        <div class="row mga-listing-heading">
            <h1><i data-i="box"></i><span class="sectionName">{{ $pageTitle }}</span></h1>
            <span class="rule" aria-hidden="true"></span>
            @if ($term !== '')<a href="{{ $catalogUrl }}">Xóa tìm kiếm <span aria-hidden="true">×</span></a>@endif
        </div>
        @if ($term === '' && $categoryDescription)
            <div class="editorial-content category-description mga-listing-note">{!! $categoryDescription !!}</div>
        @endif
        <p class="mga-listing-note"><strong>{{ number_format($products->total(), 0, ',', '.') }}</strong> phụ tùng @if ($term !== '') cho <strong>“{{ $term }}”</strong>@endif</p>
        <div id="tabs" aria-label="Nhóm phụ tùng">
            <a href="{{ route('products.index', $term === '' ? [] : ['q' => $term]) }}" @class(['active' => !$category])>Tất cả</a>
            @foreach (config('forklift.category_slugs') as $index => $slug)
                @if ($categoryUrls->has($slug))
                    <a href="{{ route('categories.show', ['category' => $slug] + ($term === '' ? [] : ['q' => $term])) }}" @class(['active' => $category?->slug === $slug])>{{ config('forklift.categories.'.($index + 1)) }}</a>
                @endif
            @endforeach
        </div>
        @if ($products->isNotEmpty())
            <div id="grid" class="grid">
                @foreach ($cards as $entry)
                    @include('store.themes.forklift.card', ['entry' => $entry])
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
