<!doctype html>
<html lang="vi">
<head>
    @include('store.metadata')
    <style>{!! file_get_contents(public_path('catalog/error.css')) !!}</style>
</head>
<body data-theme="{{ $storefront->theme ?? \App\Storefront\Storefront::DEFAULT_THEME }}">
    <main class="store-error">
        <div class="store-error-panel">
            <div class="store-error-copy">
                <a class="store-error-brand" href="{{ route('home') }}">
                    @if ($storeLogo || ($storefront->theme ?? null) === 'forklift')
                        <img src="{{ $storeLogo ?? asset('themes/forklift/logo.png') }}" alt="{{ $storeName }}">
                    @elseif ($storeName === 'MGA Forklift')
                        <strong>MGA</strong><span>FORKLIFT</span>
                    @else
                        <strong>{{ $storeName }}</strong>
                    @endif
                </a>
                <p class="store-error-code">Lỗi {{ $status }}</p>
                <h1>{{ $heading }}</h1>
                <p class="store-error-description">{{ $description }}</p>
                @if ($actionUrl)
                    <a class="sub-button store-error-action" href="{{ $actionUrl }}">{{ $actionLabel }} <span aria-hidden="true">↗</span></a>
                @elseif ($status === 404)
                    @include('store.catalog-search', ['catalogUrl' => route('products.index'), 'searchLabel' => 'Tìm phụ tùng', 'term' => ''])
                @endif
                <a class="store-error-home" href="{{ route('home') }}"><span aria-hidden="true">←</span> Về trang chủ</a>
            </div>
        </div>
    </main>
</body>
</html>
