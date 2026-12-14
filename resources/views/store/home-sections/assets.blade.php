@push('store-styles')
    <link rel="stylesheet" href="{{ asset('storefront-editor/home-layout.css') }}">
    <link rel="stylesheet" href="{{ asset('catalog/hero-cover.css') }}?v={{ sha1_file(public_path('catalog/hero-cover.css')) }}">
    @if ($homePreview)
        <link rel="stylesheet" href="{{ asset('storefront-editor/preview.css') }}?v={{ sha1_file(public_path('storefront-editor/preview.css')) }}">
    @endif
@endpush

@push('store-scripts')
    <script src="{{ asset('catalog/hero-cover.js') }}?v={{ sha1_file(public_path('catalog/hero-cover.js')) }}" defer></script>
@endpush
