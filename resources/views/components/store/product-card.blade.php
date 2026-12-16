@props(['product', 'homePreview' => false])

@php($detailUrl = route('products.show', $product->slug))
<article class="product-card" @unless($homePreview) data-product-actions data-product-sku="{{ $product->sku }}" @endunless>
    <a href="{{ $detailUrl }}" data-product-link @if ($homePreview) data-home-record="products" data-record-id="{{ $product->id }}" @endif>
        <div class="product-photo">
            <x-store.product-image :src="$product->imageUrl()" width="400" height="300" loading="lazy" />
        </div>
        <div class="product-copy">
            <p data-product-category>{{ $product->category->name }}</p>
            <h3>{{ $product->name }}</h3>
            @if ($product->sku)<small>Mã {{ $product->sku }}</small>@endif
            @if ($availability = $product->variantAvailabilityLabel())<small data-product-availability>{{ $availability }}</small>@endif
            <strong><span data-product-price>{{ $product->priceLabel() }}</span> <span aria-hidden="true">↗</span></strong>
        </div>
    </a>
    @unless($homePreview)
        @include('store.product-card-actions')
    @endunless
</article>
