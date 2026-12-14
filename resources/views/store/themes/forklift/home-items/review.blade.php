<figure>
    <img @if (filled($item['image'] ?? null)) src="{{ asset($item['image']) }}" @endif
        width="780" height="520" alt="" loading="lazy" decoding="async" data-item-media="image">
    <figcaption>
        <blockquote data-item-text="quote">{{ $item['quote'] ?? '' }}</blockquote>
        <strong data-item-text="name">{{ $item['name'] ?? '' }}</strong>
        <span class="job" data-item-text="job">{{ $item['job'] ?? '' }}</span>
    </figcaption>
</figure>
