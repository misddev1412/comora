<article>
    <a class="part-link" href="{{ $entry['url'] }}" @if ($quickPreview ?? true) data-part="{{ $entry['id'] }}" @endif
        @if ($homePreview ?? false) data-home-record="products" data-record-id="{{ $entry['recordId'] }}" @endif>
        <x-store.product-image :src="$entry['image']" :alt="$entry['name']" />
        <div>
            <small>{{ $entry['category'] }}</small>
            <h3>{{ $entry['name'] }}</h3>
            @if ($entry['availabilityLabel'])<small>{{ $entry['availabilityLabel'] }}</small>@endif
        </div>
        <span class="line {{ $entry['price'] === null ? 'quote' : 'priced' }}">
            @if ($entry['price'] === null)
                {{ $entry['priceLabel'] }}
            @else
                <strong>{{ $entry['priceLabel'] }}</strong>
            @endif
            <svg aria-hidden="true" viewBox="0 0 24 24"><path d="M3 12h18m-7-7 7 7-7 7"/></svg>
        </span>
    </a>
</article>
