@php($appearance = app(\App\Admin\AdminAppearance::class))
<meta name="comora-admin-theme" content="{{ $appearance->activeTheme ? 'custom' : $appearance->preset }}">
<link rel="stylesheet" href="{{ asset('themes/admin/tokens.css') }}?v={{ sha1_file(public_path('themes/admin/tokens.css')) }}">
<link rel="stylesheet" href="{{ asset('catalog/menu-icons.css') }}?v={{ sha1_file(public_path('catalog/menu-icons.css')) }}">
@if ($includePanel ?? true)
    <link rel="stylesheet" href="{{ asset('themes/admin/panel.css') }}?v={{ sha1_file(public_path('themes/admin/panel.css')) }}">
    <script src="{{ asset('themes/admin/upload-image-crop.js') }}?v={{ sha1_file(public_path('themes/admin/upload-image-crop.js')) }}" defer></script>
@endif
<link rel="stylesheet" href="{{ asset('themes/admin/media-preview.css') }}?v={{ sha1_file(public_path('themes/admin/media-preview.css')) }}">
<script src="{{ asset('themes/admin/media-preview.js') }}?v={{ sha1_file(public_path('themes/admin/media-preview.js')) }}" defer></script>
<style>
    :root {
    @foreach (\App\Admin\AdminAppearance::cssVariables($appearance->settings) as $key => $value)
        --{{ $key }}: {{ $value }};
    @endforeach
    }
</style>
