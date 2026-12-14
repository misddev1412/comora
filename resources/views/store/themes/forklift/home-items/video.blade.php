<div>
    @foreach (['title', 'description', 'cover', 'source'] as $key)
        <span data-video-field="{{ $key }}" @if (in_array($key, ['cover', 'source'])) data-item-media-text="{{ $key }}" @else data-item-text="{{ $key }}" @endif>{{ filled($item[$key] ?? null) && in_array($key, ['cover', 'source']) ? asset($item[$key]) : ($item[$key] ?? '') }}</span>
    @endforeach
</div>
