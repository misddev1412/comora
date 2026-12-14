@php
    $fullWidth = $storefront->heroIsFullWidth();
    $heroFallback = asset('themes/forklift/fleet.jpg');
    $savedImages = $storefront->heroImages();
    $heroImages = $homeLayout->heroImages($section, $savedImages);
    $hasCoverMedia = $fullWidth || filled($heroImages[0]['desktop']) || filled($heroImages[0]['mobile']);
@endphp
<div @class(['wrap' => ! $fullWidth, 'store-hero-edge' => $fullWidth]) @if ($homePreview) data-home-block="{{ $section }}" @endif>
<section @class(['hero', 'store-hero-full' => $fullWidth]) @include('store.home-sections.attributes', ['root' => false])>
@if ($homePreview || $hasCoverMedia)
    @if ($homePreview && ! $fullWidth)
        <div class="photo store-preview-theme-photo" aria-hidden="true"></div>
    @endif
    @include('store.home-sections.hero-images')
@else
    <div class="photo" aria-hidden="true"></div>
@endif
<div class=copy>
<label><x-store.home-text :$homeLayout :$section field="label" :default="$storefront->option('name', 'MGA FORKLIFT')" :preview="$homePreview" /></label>
<h1><x-store.home-text :$homeLayout :$section field="title" :default="$storefront->option('hero_title', 'Phụ tùng xe nâng')" :preview="$homePreview" /><br>
<em><x-store.home-text :$homeLayout :$section field="accent" :default="$storefront->option('hero_accent', 'chính hãng')" :preview="$homePreview" /></em>
</h1>
<p><x-store.home-text :$homeLayout :$section field="description" :default="$defaultHeroDescription" :preview="$homePreview" /></p>
<div class=flex>
@php($browseUrl = $homeLayout->value($section, 'browse-url', '#parts'))
@php($contactUrl = $homeLayout->value($section, 'contact-url', '#contact'))
<a href="{{ !$homePreview && $browseUrl === '#parts' ? ($homeLayout->anchor('catalog', 'parts') ?? route('products.index')) : $browseUrl }}" @include('store.home-sections.data-attributes', ['field' => 'browse-url', 'property' => 'href', 'default' => '#parts']) class=cta><x-store.home-text :$homeLayout :$section field="browse" default="Xem phụ tùng" :preview="$homePreview" /> <i data-i="arrow">
</i>
</a>
<a href="{{ !$homePreview && $contactUrl === '#contact' ? ($homeLayout->anchor('contact', 'contact') ?? route('quote.show').'#yeu-cau') : $contactUrl }}" @include('store.home-sections.data-attributes', ['field' => 'contact-url', 'property' => 'href', 'default' => '#contact'])><x-store.home-text :$homeLayout :$section field="contact" default="Liên hệ tư vấn" :preview="$homePreview" /></a>
</div>
</div>
@include('store.home-sections.hero-controls')
</section>
</div>
