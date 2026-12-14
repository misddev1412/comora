<div class="wrap" @if ($homePreview) data-home-block="{{ $section }}" @endif>
<div class="phones topContacts" data-item-list="{{ $section }}" data-hide-empty="{{ $section }}" @if (!$homeLayout->items($section)) hidden @endif @include('store.home-sections.attributes', ['root' => false])>
@include('store.themes.forklift.home-sections.phone-list', ['phoneSection' => $section])
</div>
</div>
