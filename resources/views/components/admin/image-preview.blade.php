@props(['src', 'label', 'previewKey', 'variant' => 'photo', 'video' => false, 'fallback' => false])

<figure class="admin-image-preview admin-image-preview--{{ $variant }}"
    wire:key="preview-{{ sha1($previewKey.'|'.$src) }}">
    <button type="button" class="admin-image-preview-trigger" data-media-preview="{{ $src }}"
        data-media-type="{{ $video ? 'video' : 'image' }}" data-media-title="{{ $label }}"
        aria-label="{{ $video ? 'Phát video' : 'Phóng to ảnh' }} · {{ $label }}">
        @if ($video)
            <video src="{{ $src }}#t=0.1" muted playsinline preload="metadata" aria-hidden="true"></video>
            <span class="admin-image-preview-play">
                <x-filament::icon icon="heroicon-m-play" aria-hidden="true" />
            </span>
        @else
            <img src="{{ $src }}" alt="" loading="lazy" decoding="async" referrerpolicy="no-referrer">
            @if ($fallback)
                <span class="admin-image-preview-badge">Ảnh mặc định</span>
            @endif
        @endif
    </button>
</figure>
