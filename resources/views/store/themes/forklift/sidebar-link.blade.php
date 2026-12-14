@php($categoryRecord = ($homeCategoriesBySlug ?? collect())->get($slug))
@if (request()->routeIs('home', 'admin.storefront-live.preview'))
    <button onclick="choose(this)" data-catalog-label="{{ $label }}" @if (($homePreview ?? false) && $categoryRecord) data-home-record="categories" data-record-id="{{ $categoryRecord->id }}" @endif>{{ $categoryRecord?->name ?? $label }}<span>›</span></button>
@else
    <a href="{{ ($categoryUrls[$slug] ?? null) ?: route('products.index', ['q' => $label]) }}">{{ $label }}<span>›</span></a>
@endif
