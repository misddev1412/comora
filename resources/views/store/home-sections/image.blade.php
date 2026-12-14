<section class="wrap home-content-section" @include('store.home-sections.attributes')>
    <h2><x-store.home-text :$homeLayout :$section field="title" default="Hình ảnh" :preview="$homePreview" /></h2>
    @php($fallback = asset($storefront->theme === 'forklift' ? 'themes/forklift/fleet.jpg' : 'catalog/workshop.webp'))
    <img src="{{ $homeLayout->value($section, 'image', $fallback) }}"
        alt="{{ $homeLayout->value($section, 'alt', '') }}" loading="lazy"
        @include('store.home-sections.data-attributes', ['field' => 'image', 'property' => 'src', 'default' => $fallback])
        @if ($homePreview) data-home-alt-default="" @endif>
    @if ($homePreview)
        <span hidden @include('store.home-sections.data-attributes', ['field' => 'alt', 'property' => 'text', 'default' => ''])></span>
    @endif
    <p><x-store.home-text :$homeLayout :$section field="description" default="Chú thích ảnh" :preview="$homePreview" /></p>
</section>
