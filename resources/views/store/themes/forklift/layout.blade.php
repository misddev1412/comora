<!doctype html>
<html lang="vi">
<head>
    @include('store.metadata')
    <link rel="stylesheet" href="{{ asset('catalog/product-image.css') }}">
    <link rel="stylesheet" href="{{ asset('themes/forklift/style.css') }}?v={{ sha1_file(public_path('themes/forklift/style.css')) }}">
    <link rel="stylesheet" href="{{ asset('catalog/directory.css') }}?v={{ sha1_file(public_path('catalog/directory.css')) }}">
    <link rel="stylesheet" href="{{ asset('catalog/menu-icons.css') }}?v={{ sha1_file(public_path('catalog/menu-icons.css')) }}">
    <link rel="stylesheet" href="{{ asset('themes/forklift/storefront.css') }}?v={{ sha1_file(public_path('themes/forklift/storefront.css')) }}">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    @if (($productPreview ?? false) || request()->routeIs('products.*', 'categories.*', 'quote.*', 'articles.*', 'orders.*'))
        <link rel="stylesheet" href="{{ asset('catalog/subpages.css') }}?v={{ sha1_file(public_path('catalog/subpages.css')) }}">
    @endif
    @if (($productPreview ?? false) || request()->routeIs('products.show', 'categories.show', 'articles.*'))
        <link rel="stylesheet" href="{{ asset('catalog/editorial.css') }}">
    @endif
    @stack('store-styles')
    <link rel="stylesheet" href="{{ asset('catalog/product-quick-view.css') }}?v={{ sha1_file(public_path('catalog/product-quick-view.css')) }}">
</head>
<body data-theme="forklift"
    data-theme-assets="{{ asset('themes/forklift') }}"
    data-product-fallback="{{ $storefront->productFallbackUrl() }}"
    data-cart-url="{{ route('quote.show') }}">
@if ($themePreview ?? false)
    @include('store.theme-preview-bar')
@endif
    @include('store.themes.forklift.header')
    @yield('content')
    @include('store.themes.forklift.footer')
    @yield('theme-data')
    <script src="{{ asset('themes/forklift/storefront.js') }}?v={{ sha1_file(public_path('themes/forklift/storefront.js')) }}" defer></script>
@stack('store-scripts')
@include('store.visit-script')
@include('store.product-quick-view')
</body>
</html>
