@if (config('app.surface') === 'app' && request()->routeIs('home', 'products.*', 'categories.*', 'articles.*', 'quote.show', 'orders.track', 'orders.lookup'))
    <script src="{{ asset('catalog/storefront-visits.js') }}?v={{ sha1_file(public_path('catalog/storefront-visits.js')) }}"
        data-endpoint="{{ route('storefront.visits.store', absolute: false) }}"
        data-csrf="{{ csrf_token() }}" defer></script>
@endif
