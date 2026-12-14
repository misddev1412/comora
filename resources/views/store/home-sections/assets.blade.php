@push('store-styles')
    <link rel="stylesheet" href="{{ asset('storefront-editor/home-layout.css') }}">
    @if ($homePreview)
        <link rel="stylesheet" href="{{ asset('storefront-editor/preview.css') }}">
    @endif
@endpush
