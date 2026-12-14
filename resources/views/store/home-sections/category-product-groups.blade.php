@foreach ($homeCategoryGroups as ['category' => $group, 'products' => $groupProducts])
    <section class="home-category-products" data-category-group="{{ $group->slug }}">
        <div @class(['row' => $forklift, 'intro' => ! $forklift])>
            <h2>{{ $group->name }}</h2>
            <a class="text-link" href="{{ route('categories.show', $group->slug) }}"
                @if ($homePreview) data-home-record="categories" data-record-id="{{ $group->id }}" @endif>
                Xem tất cả <span aria-hidden="true">↗</span>
            </a>
        </div>
        @if ($forklift)
            <div class="grid">
                @foreach ($groupProducts as $product)
                    @include('store.themes.forklift.card', [
                        'entry' => app(\App\Storefront\ForkliftCatalog::class)->card($product),
                        'quickPreview' => false,
                    ])
                @endforeach
            </div>
        @else
            @include('store.grid', ['products' => $groupProducts])
        @endif
    </section>
@endforeach
