{{-- One header item with a dropdown (every theme). $item: a resolved header link with 'children'. --}}
@once
    <link rel="stylesheet" href="{{ \App\Storefront\StorefrontAsset::url('catalog/header-submenu.css') }}">
    @push('store-scripts')
        <script src="{{ \App\Storefront\StorefrontAsset::url('catalog/header-submenu.js') }}" defer></script>
    @endpush
@endonce
@php($submenuUrls = [$item['url'], ...array_column($item['children'], 'url')])
<details class="header-submenu" data-header-submenu @if (collect($submenuUrls)->contains(\App\Storefront\StorefrontMenus::isCurrentUrl(...))) data-current @endif>
    <summary><x-menu-label :icon="$item['icon'] ?? null" :image="$item['image_url'] ?? null">{{ $item['label'] }}</x-menu-label></summary>
    <div class="header-submenu-panel">
        @foreach ([...($item['url'] === '#' ? [] : [\Illuminate\Support\Arr::except($item, ['children', 'icon', 'image_url'])]), ...$item['children']] as $link)
            @php($external = str_starts_with($link['url'], 'http') && parse_url($link['url'], PHP_URL_HOST) !== request()->getHost())
            <a href="{{ $link['url'] }}" @if (\App\Storefront\StorefrontMenus::isCurrentUrl($link['url'])) aria-current="page" @endif @if ($external) target="_blank" rel="noopener noreferrer" @endif><x-menu-label :icon="$link['icon'] ?? null" :image="$link['image_url'] ?? null">{{ $link['label'] }}</x-menu-label></a>
        @endforeach
    </div>
</details>
