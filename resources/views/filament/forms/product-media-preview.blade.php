@php
    $cover = $cover ?? false;
    $path = $getState();
    $fallback = $cover && blank($path);
    $src = match (true) {
        $fallback => app(\App\Storefront\Storefront::class)->productFallbackUrl(),
        is_string($path) && str_starts_with(strtolower($path), 'https://') && filter_var($path, FILTER_VALIDATE_URL) => $path,
        is_string($path) && preg_match('~^/catalog/[a-z0-9._-]+\.(?:jpg|jpeg|png|webp|avif|gif|mp4|webm)$~i', $path) => asset(ltrim($path, '/')),
        default => null,
    };
    $isVideo = $src && \App\Media\MediaStorage::isVideoUrl($src);
    $isCover = ! $cover && filled($path) && $field->makeGetUtility()('../../image_path') === $path;
    $name = $src ? rawurldecode(basename((string) parse_url($src, PHP_URL_PATH))) : '';
@endphp

<x-dynamic-component :component="$getFieldWrapperView()" :field="$field">
    <div class="product-media-preview">
        @if ($src)
            <x-admin.image-preview :src="$src" :variant="$cover ? 'product-cover' : 'product-tile'" :video="(bool) $isVideo"
                :label="$cover ? 'Ảnh đại diện' : ($name ?: 'Tệp media')" :preview-key="$getStatePath()" :fallback="$fallback"
                :size="$cover ? \App\Media\ImageSize::PHOTO : null" />
        @else
            @include('filament.forms.product-media-empty', ['tile' => true])
        @endif
        @unless ($cover)
            <div class="product-media-tile-caption">
                <span class="product-media-filename" title="{{ $name }}">{{ $name ?: 'Tệp media' }}</span>
                <span class="product-media-type">{{ $isCover ? 'Ảnh đại diện' : ($isVideo ? 'Video' : 'Ảnh') }}</span>
            </div>
        @endunless
    </div>
</x-dynamic-component>
