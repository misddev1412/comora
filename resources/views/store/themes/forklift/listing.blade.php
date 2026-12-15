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

<div @class(['layout mga-listing', 'has-directory-sidebar' => $storeMenus['directory']['placement'] !== 'dropdown'])>
    @if ($storeMenus['directory']['placement'] !== 'dropdown')
        @include('store.categories')
    @endif
    <section class="content" id="parts" aria-label="Danh sách phụ tùng">
        <div class="row mga-listing-heading">
            <h1>
                @if ($term !== '' || (! $category?->image_url && (! $category?->icon || $category->icon === 'none')))
                    <i data-i="box"></i>
                @endif
                <x-menu-label class="sectionName" :icon="$term === '' ? $category?->icon : null"
                    :image="$term === '' ? $category?->image_url : null">{{ $pageTitle }}</x-menu-label>
            </h1>
            <span class="rule" aria-hidden="true"></span>
            @if ($term !== '')<a href="{{ $catalogUrl }}">Xóa tìm kiếm <span aria-hidden="true">×</span></a>@endif
        </div>
        @if ($term === '' && $categoryDescription)
            <div class="editorial-content category-description mga-listing-note">{!! $categoryDescription !!}</div>
        @endif
        <p class="mga-listing-note"><strong>{{ number_format($products->total(), 0, ',', '.') }}</strong> phụ tùng @if ($term !== '') cho <strong>“{{ $term }}”</strong>@endif</p>
        <div id="tabs" aria-label="Nhóm phụ tùng">
            <a href="{{ route('products.index', $term === '' ? [] : ['q' => $term]) }}" @class(['active' => !$category])>Tất cả</a>
            @foreach ($categories as $entry)
                <a href="{{ route('categories.show', ['category' => $entry->slug] + ($term === '' ? [] : ['q' => $term])) }}"
                    @class(['active' => $category?->is($entry)])>
                    <x-menu-label :icon="$entry->icon" :image="$entry->image_url">{{ $entry->name }}</x-menu-label>
                </a>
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
