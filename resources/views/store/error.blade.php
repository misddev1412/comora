<!doctype html>
<html lang="vi">
<head>
    @include('store.metadata')
    <link rel="stylesheet" href="{{ asset('catalog/store.css') }}?v={{ sha1_file(public_path('catalog/store.css')) }}">
    <link rel="stylesheet" href="{{ asset('catalog/subpages.css') }}?v={{ sha1_file(public_path('catalog/subpages.css')) }}">
    @include('store.detail-styles')
    @stack('store-styles')
</head>
<body data-theme="{{ $storefront->theme }}">
    <main class="wrap subpage store-error">
        <div class="category-detail-hero store-error-panel">
            <div class="category-detail-intro detail-enter">
                <a class="wordmark store-error-brand" href="{{ route('home') }}">
                    @if ($storeLogo || $storefront->theme === 'forklift')
                        <img src="{{ $storeLogo ?? asset('themes/forklift/logo.png') }}" alt="{{ $storeName }}">
                    @elseif ($storeName === 'MGA Forklift')
                        <strong>MGA</strong><span>FORKLIFT</span>
                    @else
                        <strong>{{ $storeName }}</strong>
                    @endif
                </a>
                <p class="detail-eyebrow">Lỗi {{ $status }}</p>
                <h1>{{ $heading }}</h1>
                <p class="catalog-intro-copy">{{ $description }}</p>
                @if ($actionUrl)
                    <a class="sub-button store-error-action" href="{{ $actionUrl }}">{{ $actionLabel }} <span aria-hidden="true">↗</span></a>
                @else
                    @include('store.catalog-search', ['catalogUrl' => route('products.index'), 'searchLabel' => 'Tìm phụ tùng', 'term' => ''])
                @endif
                <a class="store-error-home" href="{{ route('home') }}"><span aria-hidden="true">←</span> Về trang chủ</a>
            </div>
        </div>
    </main>
</body>
</html>
