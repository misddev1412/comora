@php
    $linkType = $item['link_type'] ?? 'directory';
    $tag = in_array($linkType, ['internal', 'external'], true) ? 'a' : 'button';
@endphp
<{{ $tag }} class="service-card" data-service-action="{{ $linkType }}"
    @if ($tag === 'a') href="{{ $item['url'] }}"
        @if ($linkType === 'external') target="_blank" rel="noopener noreferrer" @endif
    @else type="button"
    @endif>
    <span class="service-card-icon" data-i="{{ $item['icon'] ?? 'gear' }}" aria-hidden="true"></span>
    <div><span data-item-text="title">{{ $item['title'] ?? '' }}</span><small data-item-text="description">{{ $item['description'] ?? '' }}</small></div>
    <i data-i="arrow" aria-hidden="true"></i>
</{{ $tag }}>
