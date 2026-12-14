<div class="wrap" @if ($homePreview) data-home-block="{{ $section }}" @endif>
<section class="voices" aria-label="Khách hàng nói gì" aria-roledescription="Trình chiếu" @include('store.home-sections.attributes', ['root' => false])>
<h2><x-store.home-text :$homeLayout :$section field="title" default="Khách hàng nói gì?" :preview="$homePreview" /></h2>
<div class="reviewBox" tabindex="0" data-hide-empty="{{ $section }}" @if (!$homeLayout->items($section)) hidden @endif>
<div class="reviewTrack" data-item-list="{{ $section }}">
@foreach ($homeLayout->items($section) as $item)
    @include('store.themes.forklift.home-items.review', ['item' => $item])
@endforeach
</div>
<div class="reviewNav">
<div class="pages">
</div>
<button aria-label="Tạm dừng" class="pauseSlide">Ⅱ</button>
<button data-i="arrow" aria-label="Nhận xét trước" class="previous">
</button>
<button data-i="arrow" aria-label="Nhận xét tiếp theo" class="next">
</button>
</div>
</div>
<small><x-store.home-text :$homeLayout :$section field="note" default="Tên và nhận xét là nội dung mẫu. Ảnh chỉ dùng để minh họa. Ảnh © Rawpixel." :preview="$homePreview" /></small>
</section>
</div>
