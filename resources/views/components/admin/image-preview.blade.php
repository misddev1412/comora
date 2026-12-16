@props(['src', 'label', 'previewKey', 'variant' => 'photo', 'video' => false, 'fallback' => false, 'size' => null])

<figure class="admin-image-preview admin-image-preview--{{ $variant }}"
    @if ($size) style="--admin-preview-ratio: {{ $size[0] }} / {{ $size[1] }}" @endif
    wire:key="preview-{{ sha1($previewKey.'|'.$src) }}">
    @if ($src)
        <button type="button" class="admin-image-preview-trigger" data-media-preview="{{ $src }}"
            data-media-type="{{ $video ? 'video' : 'image' }}" data-media-title="{{ $label }}"
            aria-label="{{ $video ? 'Phát video' : 'Phóng to ảnh' }} · {{ $label }}">
            @if ($video)
                <video src="{{ $src }}#t=0.1" muted playsinline preload="metadata" aria-hidden="true"></video>
                <span class="admin-image-preview-play">
                    <x-filament::icon icon="heroicon-m-play" aria-hidden="true" />
                </span>
            @else
                <img src="{{ $src }}" alt="" loading="lazy" decoding="async" referrerpolicy="no-referrer"
                    @if ($size) width="{{ $size[0] }}" height="{{ $size[1] }}" @endif>
                @if ($fallback)
                    <span class="admin-image-preview-badge">Ảnh mặc định</span>
                @endif
            @endif
        </button>
    @elseif ($size)
        <div class="admin-image-placeholder">
            <x-filament::icon icon="heroicon-o-photo" aria-hidden="true" />
            <span>{{ \App\Media\ImageSize::label($size) }}</span>
        </div>
    @endif
    @if ($size && $src)
        <figcaption>Kích thước gợi ý {{ \App\Media\ImageSize::label($size) }}</figcaption>
    @endif
</figure>
