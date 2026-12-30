<div class="article-detail" role="article" aria-labelledby="article-title">
    <div class="article-detail-lead detail-enter">
        <div class="article-detail-meta">
            <span>Tin tức</span>
            @if ($article->published_at)
                <time datetime="{{ $article->published_at->toAtomString() }}">{{ $article->published_at->timezone('Asia/Ho_Chi_Minh')->format('d/m/Y') }}</time>
            @endif
        </div>
        <h1 id="article-title" @if ($article->title_color) style="color: {{ $article->title_color }}" @endif>{{ $article->title }}</h1>
        @if ($article->summary)<p>{{ $article->summary }}</p>@endif
    </div>
    @if ($image)
        <img class="article-detail-cover" src="{{ $image }}" alt="" fetchpriority="high">
    @endif
    <div class="article-detail-reading">
        <div class="editorial-content article-detail-body">
            {!! $body !!}
        </div>
        @if ($showArticleNavigation ?? false)
            <aside class="article-detail-nav">
                <a class="sub-link" href="{{ route('articles.index') }}"><span aria-hidden="true">←</span> Tất cả bài viết</a>
            </aside>
        @endif
    </div>
</div>
