@foreach ($phoneItems ?? $homeLayout->items($phoneSection ?? 'phones') as $item)
    @include('store.themes.forklift.home-items.phone', ['item' => $item])
@endforeach
