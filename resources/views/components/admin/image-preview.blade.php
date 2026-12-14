@props(['src', 'label', 'previewKey', 'variant' => 'photo', 'video' => false, 'fallback' => false])

@if ($video)
    <video class="admin-image-preview-video admin-image-preview-video--{{ $variant }}" src="{{ $src }}" controls preload="{{ $variant === 'product-tile' ? 'metadata' : 'none' }}" playsinline
        aria-label="{{ $label }}" wire:key="preview-{{ sha1($previewKey.'|'.$src) }}"></video>
@else

<figure class="admin-image-preview admin-image-preview--{{ $variant }}" wire:key="preview-{{ sha1($previewKey.'|'.$src) }}" x-data="{ failed: false }">
    <a href="{{ $src }}" target="_blank" rel="noopener noreferrer" x-show="!failed"
        @if (str_starts_with($variant, 'product-')) aria-label="Xem ảnh gốc" @endif>
        <img src="{{ $src }}" alt="{{ $label }}" loading="lazy" decoding="async" referrerpolicy="no-referrer"
            x-on:load="failed = false" x-on:error="failed = true"
            x-init="failed = $el.complete && !$el.naturalWidth">
        <span>{{ $variant === 'product-cover' && $fallback ? 'Ảnh mặc định' : 'Xem ảnh gốc' }}</span>
    </a>
    <p role="status" x-cloak x-show="failed">Không tải được ảnh xem trước.</p>
</figure>
@endif
