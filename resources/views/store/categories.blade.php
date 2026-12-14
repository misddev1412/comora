@php
    $category ??= null;
    $term ??= '';
@endphp
<aside class="categories sub-categories" id="{{ isset($section) ? $homeLayout->elementId($section, 'catalog-categories') : 'catalog-categories' }}" data-home-element="catalog-categories" aria-label="Danh mục phụ tùng">
    <h2>Danh mục phụ tùng</h2>
    <ul>
        <li><a href="{{ route('products.index', $term !== '' ? ['q' => $term] : []) }}" @if (!$category) aria-current="page" @endif>Tất cả phụ tùng</a></li>
        @foreach ($categories as $entry)
            <li>
                <a href="{{ route('categories.show', ['category' => $entry->slug] + ($term !== '' ? ['q' => $term] : [])) }}" @if ($category?->is($entry)) aria-current="page" @endif @if ($homePreview ?? false) data-home-record="categories" data-record-id="{{ $entry->id }}" @endif>{{ $entry->name }} <span aria-hidden="true">›</span></a>
                @if ($entry->children->isNotEmpty())
                    <ul>
                        @foreach ($entry->children as $child)
                            <li><a href="{{ route('categories.show', ['category' => $child->slug] + ($term !== '' ? ['q' => $term] : [])) }}" @if ($category?->is($child)) aria-current="page" @endif @if ($homePreview ?? false) data-home-record="categories" data-record-id="{{ $child->id }}" @endif>{{ $child->name }}</a></li>
                        @endforeach
                    </ul>
                @endif
            </li>
        @endforeach
    </ul>
</aside>
