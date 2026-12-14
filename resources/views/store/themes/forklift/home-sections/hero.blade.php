<div class="wrap" @if ($homePreview) data-home-block="{{ $section }}" @endif>
<section class=hero @include('store.home-sections.attributes', ['root' => false])>
@php($heroImage = $homeLayout->value($section, 'image', $storefront->option('hero_url')))
<div class="photo{{ $heroImage ? ' custom-photo' : '' }}" @include('store.home-sections.data-attributes', ['field' => 'image', 'property' => 'hero-image', 'default' => $storefront->option('hero_url')])>
    @if ($heroImage)
        <img src="{{ $heroImage }}" alt="" fetchpriority="high">
    @endif
</div>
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
</section>
</div>
