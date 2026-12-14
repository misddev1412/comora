@props(['src' => null, 'alt' => ''])

@if ($src)
    <img src="{{ $src }}" alt="{{ $alt }}" {{ $attributes }}>
@else
    <img src="{{ app(\App\Storefront\Storefront::class)->productFallbackUrl() }}" alt="" class="product-image-fallback" {{ $attributes }}>
    <span class="product-image-caption">Ảnh minh họa</span>
@endif
