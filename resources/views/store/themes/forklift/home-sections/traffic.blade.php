<div class="wrap" @if ($homePreview) data-home-block="{{ $section }}" @endif>
<section class=traffic aria-label="Thống kê truy cập website" @include('store.home-sections.attributes', ['root' => false])>
<div class=trafficTitle>
<h2><x-store.home-text :$homeLayout :$section field="title" default="Thống kê truy cập website" :preview="$homePreview" /></h2>
<small>7 ngày tính đến <time datetime="2026-12-12T11:56:00+07:00">11:56 · 12/12/2026</time>
</small>
</div>
<div class=metrics>
<div data-i="visitors">
<div>
<small>Lượt truy cập</small>
<strong>29.643</strong>
</div>
</div>
<div data-i="eye">
<div>
<small>Lượt xem trang</small>
<strong>28.954</strong>
</div>
</div>
<div data-i="chart">
<div>
<small>Lượt xem trang nổi bật</small>
<strong>10.417</strong>
</div>
</div>
</div>
</section>
</div>
