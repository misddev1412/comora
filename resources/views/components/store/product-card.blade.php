@props(['product', 'homePreview' => false])

<article class="product-card">
    <a href="{{ route('products.show', $product->slug) }}" @if ($homePreview) data-home-record="products" data-record-id="{{ $product->id }}" @endif>
        <div class="product-photo">
            <x-store.product-image :src="$product->imageUrl()" width="400" height="300" loading="lazy" />
        </div>
        <div class="product-copy">
            <p>{{ $product->category->name }}</p>
            <h3>{{ $product->name }}</h3>
            @if ($product->sku)<small>Mã {{ $product->sku }}</small>@endif
            @if ($availability = $product->variantAvailabilityLabel())<small>{{ $availability }}</small>@endif
            <strong>{{ $product->priceLabel() }} <span aria-hidden="true">↗</span></strong>
        </div>
    </a>
</article>
