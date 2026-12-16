<article @unless($homePreview ?? false) data-product-actions data-product-sku="{{ $entry['sku'] }}" @endunless>
    <a class="part-link" href="{{ $entry['url'] }}" data-product-link @if ($quickPreview ?? true) data-part="{{ $entry['id'] }}" @endif
        @if ($homePreview ?? false) data-home-record="products" data-record-id="{{ $entry['recordId'] }}" @endif>
        <x-store.product-image :src="$entry['image']" :alt="$entry['name']" />
        <div>
            <small data-product-category>{{ $entry['category'] }}</small>
            <h3>{{ $entry['name'] }}</h3>
            @if ($entry['availabilityLabel'])<small data-product-availability>{{ $entry['availabilityLabel'] }}</small>@endif
        </div>
        <span class="line {{ $entry['price'] === null ? 'quote' : 'priced' }}">
            @if ($entry['price'] === null)
                <span data-product-price>{{ $entry['priceLabel'] }}</span>
            @else
                <strong data-product-price>{{ $entry['priceLabel'] }}</strong>
            @endif
            <svg aria-hidden="true" viewBox="0 0 24 24"><path d="M3 12h18m-7-7 7 7-7 7"/></svg>
        </span>
    </a>
    @unless($homePreview ?? false)
        @include('store.product-card-actions', ['detailUrl' => $entry['url']])
    @endunless
</article>
