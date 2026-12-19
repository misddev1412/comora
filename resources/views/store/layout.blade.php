<!doctype html>
<html lang="vi">
<head>
    @include('store.metadata')
    <link rel="stylesheet" href="{{ asset('catalog/product-image.css') }}">
    <link rel="stylesheet" href="{{ asset('catalog/store.css') }}?v={{ sha1_file(public_path('catalog/store.css')) }}">
    <link rel="stylesheet" href="{{ asset('catalog/directory.css') }}?v={{ sha1_file(public_path('catalog/directory.css')) }}">
    <link rel="stylesheet" href="{{ asset('catalog/menu-icons.css') }}?v={{ sha1_file(public_path('catalog/menu-icons.css')) }}">
    @if (($productPreview ?? false) || request()->routeIs('products.*', 'categories.*', 'quote.*', 'articles.*', 'orders.*'))
        <link rel="stylesheet" href="{{ asset('catalog/subpages.css') }}?v={{ sha1_file(public_path('catalog/subpages.css')) }}">
    @endif
    @if (($productPreview ?? false) || request()->routeIs('products.show', 'categories.show', 'articles.*'))
        <link rel="stylesheet" href="{{ asset('catalog/editorial.css') }}">
    @endif
    @stack('store-styles')
    <link rel="stylesheet" href="{{ asset('catalog/product-quick-view.css') }}?v={{ sha1_file(public_path('catalog/product-quick-view.css')) }}">
</head>
<body data-theme="classic">
@if ($themePreview ?? false)
    @include('store.theme-preview-bar')
@endif
<a class="skip" href="#main">Đi đến nội dung</a>
<div class="utility"><div class="wrap">
    <span>Phụ tùng &amp; dịch vụ xe nâng</span>
    @if ($storePhoneUrls['header'])
        <a href="{{ $storePhoneUrls['header'] }}">Tư vấn kỹ thuật <strong>{{ $storePhones['header'][0]['number'] }}</strong></a>
    @endif
</div></div>
<header class="header">
    <div class="wrap head">
        <a class="wordmark" href="{{ route('home') }}" aria-label="{{ $storeName }} · Trang chủ">
            @if ($storeLogo)<img src="{{ $storeLogo }}" alt="{{ $storeName }}" style="max-width:160px;max-height:50px">
            @elseif ($storeName === 'MGA Forklift')<strong>MGA</strong><span>FORKLIFT</span>
            @else<strong>{{ $storeName }}</strong>
            @endif
        </a>
        <form class="search" action="{{ route('products.index') }}" method="get" role="search">
            <input name="q" type="search" maxlength="100" value="{{ $term ?? '' }}" aria-label="Tìm mã phụ tùng hoặc model" placeholder="Tìm phụ tùng, mã hoặc model xe…">
            <button type="submit">Tìm kiếm</button>
        </form>
        <a class="cart-link" href="{{ route('quote.show') }}">Giỏ báo giá <span>{{ array_sum(session('quote.cart', [])) }}</span></a>
    </div>
    <nav class="navigation" aria-label="Điều hướng chính">
        <div class="wrap nav-links">
            @php($directory = $storeMenus['directory'])
            @if ($directory['placement'] === 'sidebar')
                <a class="catalog-link" href="{{ request()->routeIs('products.index', 'products.show', 'categories.show') ? '#catalog-categories' : route('products.index') }}"
                    @if(request()->routeIs('products.index', 'categories.show')) aria-current="page" @endif>
                    <x-menu-label :icon="$directory['icon']">{{ $directory['label'] }}</x-menu-label>
                </a>
            @else
                <details class="classic-directory" data-directory>
                    <summary class="catalog-link"><x-menu-label :icon="$directory['icon']">{{ $directory['label'] }}</x-menu-label></summary>
                    <div class="classic-directory-panel directory-tree">
                        @include('store.directory-items', ['items' => $directory['children']])
                        <a href="{{ route('products.index') }}">Xem tất cả phụ tùng <span aria-hidden="true">↗</span></a>
                    </div>
                </details>
            @endif
            @foreach ($storeMenus['header'] as $item)
                <a href="{{ $item['url'] }}" @if ($item['url'] === '/' && request()->routeIs('home')) aria-current="page" @endif>
                    <x-menu-label :icon="$item['icon'] ?? null" :image="$item['image_url'] ?? null">{{ $item['label'] }}</x-menu-label>
                </a>
            @endforeach
        </div>
    </nav>
</header>
<main id="main">
    @yield('content')
</main>
<footer class="footer">
    <div class="wrap footer-inner">
        <a class="wordmark" href="{{ route('home') }}">@if ($storeLogo)<img src="{{ $storeLogo }}" alt="{{ $storeName }}" style="max-width:160px;max-height:50px">
            @elseif ($storeName === 'MGA Forklift')<strong>MGA</strong><span>FORKLIFT</span>
            @else<strong>{{ $storeName }}</strong>
            @endif</a>
        @if ($storePhoneUrls['footer'])
            <div><strong>Hỗ trợ tìm đúng phụ tùng</strong><a href="{{ $storePhoneUrls['footer'] }}">{{ $storePhones['footer'][0]['number'] }}</a></div>
        @endif
        <div class="footer-company">
            @include('store.footer-company')
            @if (filled($storeFooter['office_address']))
                <p><strong>Văn phòng giao dịch:</strong> {{ $storeFooter['office_address'] }}</p>
            @endif
        </div>
        @include('store.footer-map')
        @foreach ($storeMenus['footer'] as $item)
            <a href="{{ $item['url'] }}"><x-menu-label :icon="$item['icon'] ?? null" :image="$item['image_url'] ?? null">{{ $item['label'] }}</x-menu-label> <span aria-hidden="true">↗</span></a>
        @endforeach
    </div>
</footer>
@stack('store-scripts')
@include('store.visit-script')
@include('store.product-quick-view')
</body>
</html>
