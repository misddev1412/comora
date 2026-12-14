@props(['links' => [], 'current'])

<nav class="sub-breadcrumbs" aria-label="Đường dẫn">
    <ol>
        <li><a href="{{ route('home') }}">Trang chủ</a></li>
        @foreach ($links as $label => $url)
            <li><span aria-hidden="true">›</span><a href="{{ $url }}">{{ $label }}</a></li>
        @endforeach
        <li><span aria-hidden="true">›</span><span aria-current="page">{{ $current }}</span></li>
    </ol>
</nav>
