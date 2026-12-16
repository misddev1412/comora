@push('store-styles')
    <link rel="stylesheet" href="{{ asset('catalog/detail.css') }}?v={{ sha1_file(public_path('catalog/detail.css')) }}">
@endpush
