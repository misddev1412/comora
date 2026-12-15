@php
    $directory = $storeMenus['directory'];
    $activeCategory = $category ?? null;
    $search = filled($term ?? '') ? ['q' => $term] : [];
@endphp
<aside class="directory-sidebar" id="{{ isset($section) ? $homeLayout->elementId($section, 'catalog-categories') : 'catalog-categories' }}"
    data-home-element="catalog-categories">
    <details open>
        <summary><x-menu-label :icon="$directory['icon']">{{ $directory['label'] }}</x-menu-label></summary>
        <div class="directory-tree">
            @include('store.directory-items', ['items' => $directory['children']])
            <a href="{{ route('products.index', $search) }}" @if (!$activeCategory) aria-current="page" @endif>
                Xem tất cả phụ tùng <span aria-hidden="true">↗</span>
            </a>
        </div>
    </details>
</aside>
