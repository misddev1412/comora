<div class="sub-article">
    <div class="sub-article-lead">
        @if ($article->published_at)
            <time datetime="{{ $article->published_at->toAtomString() }}">{{ $article->published_at->timezone('Asia/Ho_Chi_Minh')->format('d/m/Y') }}</time>
        @endif
        <x-store.page-heading :title="$article->title" :description="$article->summary" />
    </div>
    @if ($image)<img class="sub-article-cover" src="{{ $image }}" alt="" fetchpriority="high">@endif
    <div class="editorial-content sub-article-body">
        {!! $body !!}
    </div>
</div>
