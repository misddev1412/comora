@php
    $activeCategoryId = ($category ?? null)?->id;
    $isCurrent = fn (array $item): bool => ($item['link_type'] ?? null) === 'category'
        && $activeCategoryId !== null && (string) $activeCategoryId === (string) $item['target_id'];
    $containsCurrent = function (array $item) use (&$containsCurrent, $isCurrent): bool {
        return $isCurrent($item) || collect($item['children'] ?? [])->contains($containsCurrent);
    };
@endphp
@foreach ($items as $item)
    @php
        $href = $item['url'];
        if (($item['link_type'] ?? null) === 'category' && $href !== '#' && filled($term ?? '')) {
            $href .= '?'.http_build_query(['q' => $term]);
        }
    @endphp
    @if (!empty($item['children']))
        <details @if ($containsCurrent($item)) open @endif>
            <summary @include('store.themes.forklift.directory-edit-attributes')>{{ $item['label'] }}</summary>
            @if ($href !== '#')
                <a href="{{ $href }}" @if ($isCurrent($item)) aria-current="page" @endif
                    @include('store.themes.forklift.directory-edit-attributes')>Xem tất cả {{ $item['label'] }} <span aria-hidden="true">↗</span></a>
            @endif
            @include('store.themes.forklift.directory-items', ['items' => $item['children']])
        </details>
    @else
        <a href="{{ $href }}" @if ($isCurrent($item)) aria-current="page" @endif
            @include('store.themes.forklift.directory-edit-attributes')>{{ $item['label'] }} <span aria-hidden="true">↗</span></a>
    @endif
@endforeach
