<div class="store-hero-images" aria-hidden="true">
    @foreach ($heroImages as $image)
        @php($suffix = $loop->first ? '' : '-'.$loop->iteration)
        <picture data-hero-slide @if (! $loop->first) hidden @endif
            @if ($homePreview && $storefront->theme === 'forklift' && !$storefront->heroIsFullWidth() && empty($image['desktop']) && empty($image['mobile'])) data-hero-theme-fallback @endif>
            @if ($homePreview || filled($image['mobile'] ?? null))
                <source media="(max-width: 767px)"@if (!empty($image['mobile'])){{ ' ' }}srcset="{{ $image['mobile'] }}" @endif
                    @include('store.home-sections.data-attributes', ['field' => 'image-mobile'.$suffix, 'property' => 'srcset', 'default' => $savedImages[$loop->index]['mobile'] ?? ''])>
            @endif
            <img src="{{ $image['desktop'] ?? $heroFallback }}" alt=""
                @include('store.home-sections.data-attributes', ['field' => 'image'.$suffix, 'property' => 'src', 'default' => $savedImages[$loop->index]['desktop'] ?? $heroFallback])
                @if ($homePreview && empty($savedImages[$loop->index]['desktop'])) data-theme-cover-default @endif
                @if ($loop->first) fetchpriority="high" @else loading="lazy" @endif decoding="async">
        </picture>
    @endforeach
</div>
