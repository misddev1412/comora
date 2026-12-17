@extends('store.themes.forklift.layout')

@include('store.home-sections.assets')

@php
    $categoriesBySlug = $homePreview || $homeLayout->firstVisible('catalog') !== null
        ? $homeLayout->catalogCategories()->keyBy('slug')
        : collect();
    $catalogCategories = $categoriesBySlug->keyBy(fn ($category) => 'category-'.$category->id);
    $catalogGroupUrls = array_map(fn ($slug) => $categoriesBySlug->has($slug) ? route('categories.show', $slug) : null, config('forklift.category_slugs'));
    $catalogProducts = $homeCategoryGroups->mapWithKeys(fn ($group) => [
        'category-'.$group['category']->id => $group['products'],
    ]);
@endphp

@section('content')
<div class=rails aria-hidden=true>
<img src="{{ asset('themes/forklift/left.jpg') }}" alt="">
<img src="{{ asset('themes/forklift/right.jpg') }}" alt="">
</div>
<main @if ($homePreview) data-home-sections data-home-revision="{{ $homeLayout->revision }}" data-home-theme="{{ $storefront->theme }}" @endif>
    @foreach ($homeLayout->renderedSections($homePreview) as $section)
        @php($sectionType = $homeLayout->sectionType($section))
        @includeFirst(["store.themes.forklift.home-sections.{$sectionType}", "store.home-sections.{$sectionType}"])
    @endforeach
</main>

@endsection

@section('theme-data')
@if ($homePreview || $homeLayout->firstVisible('catalog') !== null)
    <script type="application/json" id="forklift-products">{!! json_encode($demoProducts->values(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) !!}</script>
@endif
@if ($homePreview)
    @foreach (['browse', 'promotion', 'latest', 'featured', 'empty'] as $source)
        <template id="catalog-item-{{ $source }}">
            @include('store.themes.forklift.home-items.catalog', ['item' => ['source' => $source, 'title' => '']])
        </template>
    @endforeach
@endif
@endsection
