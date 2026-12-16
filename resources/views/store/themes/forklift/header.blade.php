<header>
<div class="wrap top">
<a href="{{ route('home') }}">
<img class=logo src="{{ $storeLogo ?? asset('themes/forklift/logo.png') }}" alt="{{ $storeName }}">
</a>
<form action="{{ route('products.index') }}" method="get" role="search">
<i data-i="search">
</i>
<input name=q value="{{ $term ?? '' }}" type=search aria-label="Tìm phụ tùng" placeholder="Tìm phụ tùng, mã, model xe…">
<button aria-label="Tìm kiếm">Tìm kiếm</button>
</form>
@php
    $primaryPhone = $homeLayout->items('phones')[0] ?? null;
@endphp
<div class=salesMenu data-hide-empty="phones" @if (!$primaryPhone) hidden @endif>
<button class=hot aria-expanded="false" aria-controls="salesList" data-i="phone">
<div>
<small>Tư vấn · <strong data-primary-phone="name">{{ $primaryPhone['name'] ?? '' }}</strong></small><span data-primary-phone="number">{{ $primaryPhone['number'] ?? '' }}</span></div>
<svg class=chev viewBox="0 0 24 24" aria-hidden=true>
<path d="m6 9 6 6 6-6"/>
</svg>
</button>
<div id=salesList class=phones data-item-list="phones" inert>
@include('store.themes.forklift.home-sections.phone-list')
</div>
</div>
<button data-i="cart" onclick="basket()">Giỏ hàng <b id=count>{{ array_sum(session('quote.cart', [])) }}</b>
</button>
</div>
</header>
<div class=menu>
<nav class=wrap aria-label="Điều hướng chính">
@php
    $headerLinks = $storeMenus['header'];
    $directory = array_shift($headerLinks);
    $sidebarAnchor = request()->routeIs('products.index', 'products.show', 'categories.show')
        ? '#catalog-categories'
        : (isset($catalogRows) ? $homeLayout->anchor('catalog', 'catalog-categories') : null);
    $useSidebarLink = $directory['placement'] === 'sidebar' && $sidebarAnchor;
    $catalogAnchor = $homeLayout->anchor('catalog', 'parts');
    $contactAnchor = $homeLayout->anchor('contact', 'contact');
    $serviceAnchor = $homeLayout->anchor('services', 'service');
    $headerLinks = array_filter(array_map(function (array $item) use ($catalogAnchor, $contactAnchor, $serviceAnchor): array {
        $item['url'] = match ($item['url']) {
            '/#parts' => request()->routeIs('home') && $catalogAnchor ? $catalogAnchor : route('products.index'),
            '/#contact' => $contactAnchor ? '/'.$contactAnchor : route('quote.show').'#yeu-cau',
            '/#service' => $serviceAnchor ? '/'.$serviceAnchor : null,
            default => $item['url'],
        };

        return $item;
    }, $headerLinks), fn (array $item): bool => $item['url'] !== null);
@endphp
@if ($useSidebarLink)
    <a class="directory-sidebar-link" href="{{ $sidebarAnchor }}"><x-menu-label :icon="$directory['icon']">{{ $directory['label'] }}</x-menu-label></a>
@endif
<details @class(['directory', 'directory-mobile' => $useSidebarLink]) data-directory>
    <summary><x-menu-label :icon="$directory['icon']">{{ $directory['label'] }}</x-menu-label></summary>
    <div class="directory-panel">
        <div class="directory-tree">
            @include('store.directory-items', ['items' => $directory['children']])
            <a href="{{ route('products.index') }}">Xem tất cả phụ tùng <span aria-hidden="true">↗</span></a>
        </div>
        @if ($headerLinks !== [])
            <div class="directory-navigation">
                @foreach ($headerLinks as $item)
                    @include('store.themes.forklift.header-link')
                @endforeach
            </div>
        @endif
    </div>
</details>
@foreach ($headerLinks as $item)
    @include('store.themes.forklift.header-link')
@endforeach
</nav>
</div>
