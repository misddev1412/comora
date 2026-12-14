<div class="wrap" @if ($homePreview) data-home-block="{{ $section }}" @endif>
    <div id="{{ $homeLayout->elementId($section, 'service') }}" data-home-element="service" class="services"
        @include('store.home-sections.attributes', ['root' => false])
        @if ($homePreview) data-item-list="{{ $section }}" @endif>
        @foreach ($homeLayout->items($section) as $item)
            @include('store.themes.forklift.home-items.service')
        @endforeach
    </div>
</div>
