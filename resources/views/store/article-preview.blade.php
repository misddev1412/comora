<!doctype html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title }}</title>
    <link rel="stylesheet" href="{{ asset('catalog/store.css') }}">
    <link rel="stylesheet" href="{{ asset('catalog/subpages.css') }}">
    <link rel="stylesheet" href="{{ asset('catalog/editorial.css') }}">
    @include('store.detail-styles')
    @stack('store-styles')
</head>
<body data-theme="{{ $storefront->theme }}">
    <main class="wrap subpage">
        @include('store.article-content')
    </main>
</body>
</html>
