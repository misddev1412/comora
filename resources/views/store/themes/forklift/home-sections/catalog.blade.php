<div class="wrap" @if ($homePreview) data-home-block="{{ $section }}" @endif>
    <div class="layout" @include('store.home-sections.attributes', ['root' => false])>
        <div class="content" id="{{ $homeLayout->elementId($section, 'parts') }}" data-home-element="parts">
            <div class="catalog-home-items" @if ($homePreview) data-item-list="{{ $section }}" @endif>
                @foreach ($homeLayout->items($section) as $item)
                    @include('store.themes.forklift.home-items.catalog', ['item' => $item])
                @endforeach
            </div>
        </div>
    </div>
</div>
