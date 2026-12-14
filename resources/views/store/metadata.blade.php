    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title }}</title>
    <meta name="description" content="{{ $description }}">
    @if (!empty($canonical))
        <link rel="canonical" href="{{ $canonical }}">
        <meta property="og:url" content="{{ $canonical }}">
    @endif
    @if (!empty($noindex))
        <meta name="robots" content="noindex,follow">
    @endif
    <meta property="og:title" content="{{ $title }}">
    <meta property="og:description" content="{{ $description }}">
    <meta property="og:locale" content="vi_VN">
    <meta property="og:type" content="{{ isset($product) ? 'product' : 'website' }}">
    <meta property="og:image" content="{{ $image ?? $storefront->option('hero_url', asset($storefront->theme === 'forklift' ? 'themes/forklift/fleet.jpg' : 'catalog/workshop.webp')) }}">
    @isset($structuredData)
        <script type="application/ld+json">{!! json_encode($structuredData, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) !!}</script>
    @endisset
