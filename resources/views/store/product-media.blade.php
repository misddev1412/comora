@php($hasImage = collect($mediaItems)->contains('is_video', false))

<div class="product-detail-visual" data-product-gallery>
    <div class="sub-detail-media product-media-stage">
        <div class="product-media-viewport" data-media-viewport aria-label="Khung media sản phẩm">
            @if ($cover['is_video'] ?? false)
                <img data-media-image alt="{{ $product->name }}" hidden>
            @else
                <x-store.product-image :src="$cover['url'] ?? null" :alt="$product->name" data-media-image fetchpriority="high" />
            @endif
            @if (collect($mediaItems)->contains('is_video', true))
                <video data-media-video @if ($cover['is_video']) src="{{ $cover['url'] }}" @else hidden @endif
                    controls preload="none" playsinline aria-label="Video {{ $product->name }}"></video>
            @endif
            @if ($hasImage)
                <button type="button" class="product-media-enlarge" data-media-enlarge aria-haspopup="dialog"
                    aria-controls="product-image-dialog" hidden>
                    <span>Xem ảnh lớn <span aria-hidden="true">↗</span></span>
                </button>
            @endif
        </div>
    </div>

    @if ($cover)
        <div class="product-detail-thumbnails" role="group" aria-label="Ảnh và video sản phẩm" hidden>
            @foreach ($mediaItems as $media)
                <button type="button" data-media-url="{{ $media['url'] }}" data-media-type="{{ $media['is_video'] ? 'video' : 'image' }}"
                    aria-pressed="{{ $loop->first ? 'true' : 'false' }}"
                    aria-label="{{ $media['is_video'] ? 'Xem video '.$loop->iteration : ($loop->first ? 'Ảnh chính' : 'Xem ảnh '.$loop->iteration) }}">
                    @if ($media['is_video'])
                        <span class="product-media-video-thumb" aria-hidden="true"><span>▶</span> Video</span>
                    @else
                        <img src="{{ $media['url'] }}" alt="" width="64" height="64" loading="lazy">
                    @endif
                </button>
            @endforeach
        </div>
        @if ($gallery)
            <a class="sub-link product-detail-gallery-link" href="#hinh-anh">Xem thư viện <span aria-hidden="true">↓</span></a>
        @endif
    @endif

    @if ($hasImage)
        <dialog id="product-image-dialog" class="product-image-dialog" aria-labelledby="product-image-dialog-title">
            <div class="product-image-dialog-header">
                <h2 id="product-image-dialog-title">Ảnh sản phẩm</h2>
                <button type="button" class="product-image-dialog-close" data-media-close aria-label="Đóng ảnh" autofocus>×</button>
            </div>
            <div class="product-image-dialog-viewport" data-media-zoom-viewport aria-label="Ảnh đã phóng to">
                <img data-media-dialog-image alt="{{ $product->name }}">
            </div>
            <div class="product-image-dialog-footer">
                <div class="product-media-zoom" role="group" aria-label="Điều chỉnh mức phóng ảnh">
                    <button type="button" data-media-zoom="out" aria-label="Thu nhỏ ảnh" disabled>−</button>
                    <button type="button" data-media-zoom="reset" aria-label="Về kích thước ban đầu">100%</button>
                    <button type="button" data-media-zoom="in" aria-label="Phóng to ảnh">+</button>
                </div>
            </div>
        </dialog>
    @endif
</div>
