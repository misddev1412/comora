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
    <main class="wrap subpage not-found">
        <div class="category-detail-hero not-found-panel">
            <div class="category-detail-intro detail-enter">
                <a class="wordmark not-found-brand" href="{{ route('home') }}">
                    @if ($storeLogo || $storefront->theme === 'forklift')
                        <img src="{{ $storeLogo ?? asset('themes/forklift/logo.png') }}" alt="{{ $storeName }}">
                    @elseif ($storeName === 'MGA Forklift')
                        <strong>MGA</strong><span>FORKLIFT</span>
                    @else
                        <strong>{{ $storeName }}</strong>
                    @endif
                </a>
                <p class="detail-eyebrow">Lỗi 404</p>
                <h1>Không tìm thấy trang</h1>
                <p class="catalog-intro-copy">Trang bạn mở có thể đã chuyển địa chỉ. Bạn có thể tìm phụ tùng theo tên, mã hoặc model xe.</p>
                @include('store.catalog-search', ['catalogUrl' => route('products.index'), 'searchLabel' => 'Tìm phụ tùng', 'term' => ''])
                <a class="not-found-home" href="{{ route('home') }}"><span aria-hidden="true">←</span> Về trang chủ</a>
            </div>
        </div>
    </main>
</body>
</html>
