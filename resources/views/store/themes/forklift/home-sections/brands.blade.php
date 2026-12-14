<div class="wrap" @if ($homePreview) data-home-block="{{ $section }}" @endif>
<section class=brandWall @include('store.home-sections.attributes', ['root' => false])>
<h2><x-store.home-text :$homeLayout :$section field="title" default="Đối tác thương hiệu" :preview="$homePreview" /></h2>
<div class="home-partners" id="{{ $homeLayout->elementId($section, 'partners') }}" data-home-element="partners" data-item-list="{{ $section }}" data-hide-empty="{{ $section }}" @if (!$homeLayout->items($section)) hidden @endif role=list aria-label="Đối tác thương hiệu">
@foreach ($homeLayout->items($section) as $item)
    @include('store.themes.forklift.home-items.brand', ['item' => $item])
@endforeach
</div>
</section>
</div>
