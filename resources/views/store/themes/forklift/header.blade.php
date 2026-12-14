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
@php($primaryPhone = $homeLayout->items('phones')[0] ?? null)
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
<button data-i="menu" onclick="directory()">Danh mục phụ tùng</button>
@php($catalogAnchor = $homeLayout->anchor('catalog', 'parts'))
@php($contactAnchor = $homeLayout->anchor('contact', 'contact'))
@php($serviceAnchor = $homeLayout->anchor('services', 'service'))
@foreach ($storeMenus['header'] as $item)
    @php($href = match ($item['url']) {
        '/#parts' => request()->routeIs('home') && $catalogAnchor ? $catalogAnchor : route('products.index'),
        '/#contact' => $contactAnchor ? '/'.$contactAnchor : route('quote.show').'#yeu-cau',
        '/#service' => $serviceAnchor ? '/'.$serviceAnchor : null,
        default => $item['url'],
    })
    @continue($href === null)
    <a href="{{ $href }}" @if (filled($item['icon'] ?? null)) data-i="{{ $item['icon'] }}" @endif>{{ $item['label'] }}</a>
@endforeach
</nav>
</div>
