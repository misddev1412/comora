@props(['links' => [], 'current' => null])

<nav class="sub-breadcrumbs" aria-label="Đường dẫn">
    <ol>
        <li><a href="{{ route('home') }}">Trang chủ</a></li>
        @foreach ($links as $label => $url)
            <li><span aria-hidden="true">›</span><a href="{{ $url }}">{{ $label }}</a></li>
        @endforeach
        @if (filled($current))
            <li><span aria-hidden="true">›</span><span aria-current="page">{{ $current }}</span></li>
        @endif
    </ol>
</nav>
