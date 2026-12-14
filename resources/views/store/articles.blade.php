@extends('store.subpage')

@section('subpage')
<x-store.breadcrumbs current="Tin tức & kinh nghiệm" />
<x-store.page-heading title="Tin tức & kinh nghiệm" description="Hướng dẫn tra cứu phụ tùng, kiểm tra và bảo dưỡng xe nâng." />

@if ($articles->isEmpty())
    <x-store.empty-state title="Chưa có bài viết" description="Bạn vẫn có thể tra cứu phụ tùng theo mã hoặc model xe."
        :url="route('products.index')" action="Xem phụ tùng" />
@else
    <div class="sub-articles">
        @foreach ($articles as $entry)
            <div class="sub-story">
                <a href="{{ route('articles.show', $entry->slug) }}">
                    @if ($entry->image_path)
                        <img src="{{ asset($entry->image_path) }}" alt="" width="640" height="360" loading="lazy">
                    @endif
                    <div>
                        <time datetime="{{ $entry->published_at->toAtomString() }}">{{ $entry->published_at->timezone('Asia/Ho_Chi_Minh')->format('d/m/Y') }}</time>
                        <h2>{{ $entry->title }}</h2>
                        @if ($entry->summary)<p>{{ \Illuminate\Support\Str::limit($entry->summary, 150) }}</p>@endif
                        <span>Đọc bài viết ↗</span>
                    </div>
                </a>
            </div>
        @endforeach
    </div>
@endif
@endsection
