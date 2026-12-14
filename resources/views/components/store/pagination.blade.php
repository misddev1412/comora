@props(['paginator'])

@if ($paginator->hasPages())
    <nav class="sub-pagination" aria-label="Phân trang">
        @if ($paginator->previousPageUrl())<a rel="prev" href="{{ $paginator->previousPageUrl() }}">← Trang trước</a>@endif
        <span>Trang {{ $paginator->currentPage() }} / {{ $paginator->lastPage() }}</span>
        @if ($paginator->nextPageUrl())<a rel="next" href="{{ $paginator->nextPageUrl() }}">Trang sau →</a>@endif
    </nav>
@endif
