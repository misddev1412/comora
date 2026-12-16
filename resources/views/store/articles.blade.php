@extends('store.subpage')

@include('store.detail-styles')

@section('subpage')
    <x-store.breadcrumbs current="Tin tức & kinh nghiệm" />
    <div class="news-index-lead detail-enter">
        <h1>Tin tức & kinh nghiệm</h1>
        <p>Hướng dẫn tra cứu phụ tùng, kiểm tra và bảo dưỡng xe nâng.</p>
    </div>

    @if ($articles->isEmpty())
        <x-store.empty-state title="Chưa có bài viết" description="Bạn vẫn có thể tra cứu phụ tùng theo mã hoặc model xe."
            :url="route('products.index')" action="Xem phụ tùng" />
    @else
        <div class="news-index-grid">
            @foreach ($articles as $entry)
                <div @class(['news-index-story', 'news-index-lead-story' => $loop->first, 'news-index-with-cover' => $entry->image_path])>
                    <a href="{{ route('articles.show', $entry->slug) }}" aria-labelledby="news-title-{{ $entry->id }}">
                        @if ($entry->image_path)
                            <img class="news-index-cover" src="{{ asset($entry->image_path) }}" alt="" width="640" height="400"
                                @if ($loop->first) fetchpriority="high" @else loading="lazy" @endif>
                        @endif
                        <div class="news-index-copy">
                            <time class="article-detail-meta" datetime="{{ $entry->published_at->toAtomString() }}">{{ $entry->published_at->timezone('Asia/Ho_Chi_Minh')->format('d/m/Y') }}</time>
                            <h2 id="news-title-{{ $entry->id }}">{{ $entry->title }}</h2>
                            @if ($entry->summary)<p>{{ \Illuminate\Support\Str::limit($entry->summary, $loop->first ? 220 : 150) }}</p>@endif
                            <span class="news-index-link" aria-hidden="true">Đọc bài viết ↗</span>
                        </div>
                    </a>
                </div>
            @endforeach
        </div>
    @endif
@endsection
