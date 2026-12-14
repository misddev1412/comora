<div class="wrap" @if ($homePreview) data-home-block="{{ $section }}" @endif>
<section class="videos" id="{{ $homeLayout->elementId($section, 'video') }}" data-home-element="video" aria-label="Góc xe nâng MGA" aria-roledescription="Trình chiếu" @include('store.home-sections.attributes', ['root' => false])>
@php($firstVideo = $homeLayout->items($section)[0] ?? null)
<div id="{{ $homeLayout->elementId($section, 'home-video-data') }}" data-home-element="home-video-data" data-video-items data-item-list="{{ $section }}" hidden>
    @foreach ($homeLayout->items($section) as $item)
        @include('store.themes.forklift.home-items.video', ['item' => $item])
    @endforeach
</div>
<div class="filmCard">
    <div class="filmText">
        <h2><x-store.home-text :$homeLayout :$section field="title" default="Góc xe nâng MGA" :preview="$homePreview" /></h2>
        <div aria-live="polite" class="filmInfo" data-hide-empty="{{ $section }}" @if (!$firstVideo) hidden @endif>
            <h3>{{ $firstVideo['title'] ?? '' }}</h3>
            <p>{{ $firstVideo['description'] ?? '' }}</p>
        </div>
        <div class="filmControls" data-hide-empty="{{ $section }}" @if (!$firstVideo) hidden @endif>
            <button class="filmPrev" aria-label="Video trước" data-i="arrow"></button>
            <button class="filmNext" aria-label="Video tiếp theo" data-i="arrow"></button>
            <button class="filmPause" aria-label="Tạm dừng chuyển slide">Ⅱ</button>
            <div class="filmDots"></div>
        </div>
    </div>
    <div class="filmStage" data-hide-empty="{{ $section }}" @if (!$firstVideo) hidden @endif>
        @if ($firstVideo)
            <button class="filmCover" aria-label="Phát video: {{ $firstVideo['title'] }}">
                <img src="{{ asset($firstVideo['cover']) }}" alt="">
                <span><svg viewBox="0 0 24 24"><path d="M6 3L21 12L6 21Z"/></svg></span>
            </button>
        @endif
    </div>
</div>
</section>
</div>
