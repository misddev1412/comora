<div class="wrap" @if ($homePreview) data-home-block="{{ $section }}" @endif>
<section @include('store.home-sections.attributes', ['root' => false])>
<div class=row>
<h2><x-store.home-text :$homeLayout :$section field="title" default="Tin tức & kinh nghiệm" :preview="$homePreview" /></h2>
<a href="{{ $homeLayout->value($section, 'browse-url', $homeArticles->filter()->isEmpty() ? 'https://phutungxenangvn.net/news' : route('articles.index')) }}" @include('store.home-sections.data-attributes', ['field' => 'browse-url', 'property' => 'href', 'default' => $homeArticles->filter()->isEmpty() ? 'https://phutungxenangvn.net/news' : route('articles.index')])><x-store.home-text :$homeLayout :$section field="browse" default="Tất cả bài viết" :preview="$homePreview" /> <i data-i="arrow">
</i>
</a>
</div>
<div class=newstabs aria-label="Chuyên mục tin tức">
<button aria-pressed="true" type="button" onclick="newsTab(0, this)">Tất cả</button>
<button aria-pressed="false" type="button" onclick="newsTab(1, this)">Thay thế phụ tùng</button>
<button aria-pressed="false" type="button" onclick="newsTab(2, this)">Nhận biết sự cố</button>
<button aria-pressed="false" type="button" onclick="newsTab(3, this)">Bảo dưỡng</button>
</div>
<div class="stories" id="{{ $homeLayout->elementId($section, 'stories') }}" data-home-element="stories">
@foreach ([
    ['huong-dan-thay-the-phu-tung-xe-nang-10-tan', 'Hướng dẫn thay thế phụ tùng xe nâng 10 tấn', 'Thay thế phụ tùng', '11/04/2026', 'a29.webp'],
    ['dau-hieu-xe-nang-can-thay-phu-tung-ngay-de-tranh-hong-hoc-nghiem-trong', 'Dấu hiệu xe nâng cần thay phụ tùng ngay để tránh hỏng hóc nghiêm trọng', 'Nhận biết sự cố', '29/12/2025', 'a30.webp'],
    ['huong-dan-bao-duong-xe-nang-dung-cach-giup-keo-dai-tuoi-tho-and-giam-chi-phi-sua-chua', 'Hướng dẫn bảo dưỡng xe nâng đúng cách giúp kéo dài tuổi thọ và giảm chi phí sửa chữa', 'Bảo dưỡng', '29/12/2025', 'workshop.png'],
] as $index => [$slug, $title, $topic, $date, $cover])
    @php($article = $homeArticles[$index])
    <a href="{{ $article ? route('articles.show', $article->slug) : 'https://phutungxenangvn.net/tin-tuc/'.$slug }}"
        @if ($homePreview && $article) data-home-record="articles" data-record-id="{{ $article->id }}" @endif>
        <img loading="lazy" src="{{ asset($article?->image_path ?: 'themes/forklift/'.$cover) }}" alt="">
        <div>
            <small>{{ $topic }} · {{ $article?->published_at?->timezone('Asia/Ho_Chi_Minh')->format('d/m/Y') ?? $date }}</small>
            <h3>{{ $article?->title ?? $title }}</h3>
            <span>Đọc bài viết <svg aria-hidden="true" viewBox="0 0 24 24"><path d="M3 12h18m-7-7 7 7-7 7"/></svg></span>
        </div>
    </a>
@endforeach
</div>
</section>
</div>
