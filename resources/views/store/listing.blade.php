@extends('store.subpage')

@include('store.detail-styles')

@section('subpage')
    @php
        $catalogUrl = route('products.index');
        $pageTitle = $term === '' ? $heading : 'Kết quả tìm kiếm';
        $crumbs = $term === '' ? [] : [$heading => $catalogUrl];
        $search = $term === '' ? [] : ['q' => $term];
    @endphp
    <x-store.breadcrumbs :links="$crumbs" :current="$pageTitle" />

    <div class="category-detail-hero catalog-listing-hero">
        <div class="category-detail-intro detail-enter">
            <h1>{{ $pageTitle }}</h1>
            @if ($term === '')
                <p class="catalog-intro-copy">Tra cứu phụ tùng theo tên, mã hoặc model xe nâng.</p>
            @endif
            @include('store.catalog-search', ['searchLabel' => 'Tìm phụ tùng'])
        </div>
    </div>

    @if ($categories->isNotEmpty())
        <div class="category-detail-groups" role="navigation" aria-label="Nhóm phụ tùng">
            @foreach ($categories as $entry)
                <a href="{{ route('categories.show', ['category' => $entry->slug] + $search) }}">
                    <x-menu-label :icon="$entry->icon" :image="$entry->image_url">{{ $entry->name }}</x-menu-label>
                    <span aria-hidden="true">↗</span>
                </a>
            @endforeach
        </div>
    @endif

    @include('store.catalog-results', ['resultsTitle' => $term === '' ? 'Tất cả phụ tùng' : 'Phụ tùng phù hợp'])
@endsection
