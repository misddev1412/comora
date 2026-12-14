@php($appearance = app(\App\Admin\AdminAppearance::class))
<meta name="comora-admin-theme" content="{{ $appearance->activeTheme ? 'custom' : $appearance->preset }}">
<link rel="stylesheet" href="{{ asset('themes/admin/tokens.css') }}">
@if ($includePanel ?? true)
    <link rel="stylesheet" href="{{ asset('themes/admin/panel.css') }}">
@endif
<link rel="stylesheet" href="{{ asset('themes/admin/media-preview.css') }}">
<script src="{{ asset('themes/admin/media-preview.js') }}" defer></script>
<style>
    :root {
    @foreach (\App\Admin\AdminAppearance::cssVariables($appearance->settings) as $key => $value)
        --{{ $key }}: {{ $value }};
    @endforeach
    }
</style>
