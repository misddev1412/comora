<div role="listitem">
    <img @if (filled($item['image'] ?? null)) src="{{ asset($item['image']) }}" @endif
        alt="{{ $item['name'] ?? '' }}" data-item-media="image" data-item-alt="name" style="--brandWidth:122px">
</div>
