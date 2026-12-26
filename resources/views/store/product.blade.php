@extends('store.subpage')

@include('store.detail-styles')

@if ($variants->isNotEmpty())
    @push('store-scripts')
        <script src="{{ asset('catalog/product-variants.js') }}?v={{ sha1_file(public_path('catalog/product-variants.js')) }}" defer></script>
    @endpush
@endif

@push('store-scripts')
    <script src="{{ asset('catalog/product-gallery.js') }}?v={{ sha1_file(public_path('catalog/product-gallery.js')) }}" defer></script>
@endpush

@if ($productPreview)
    @push('store-scripts')
        <script>
            document.addEventListener('click', event => {
                if (event.target.closest('a[href]:not([href^="#"])')) {
                    event.preventDefault();
                }
            }, true);
            document.addEventListener('submit', event => {
                event.preventDefault();
                event.stopImmediatePropagation();
            }, true);
        </script>
    @endpush
@endif

@section('subpage')
@php
    $category = $product->category;
    $gallery = $product->galleryMedia();
    $mediaItems = $image ? [['url' => $image, 'is_video' => false], ...$gallery] : $gallery;
    $cover = $mediaItems[0] ?? null;
    $summary = $product->summary ?: ($productBody ? null : $product->description);
    $showSummary = filled($summary) && str($summary)->squish()->lower()->toString() !== str($product->name)->squish()->lower()->toString();
    $specifications = $product->specifications ?? [];
    $hasSpecs = $product->brand || $specifications || $product->forkliftModels->isNotEmpty();
    $breadcrumbs = ['Phụ tùng' => route('products.index')];
    if ($category) {
        $breadcrumbs[$category->name] = route('categories.show', $category->slug);
    }
@endphp
<x-store.breadcrumbs :links="$breadcrumbs" />
<div @class(['sub-catalog', 'product-page-layout', 'has-directory-sidebar' => $storeMenus['directory']['placement'] !== 'dropdown'])>
    @if ($storeMenus['directory']['placement'] !== 'dropdown')
        @include('store.categories')
    @endif
    <div class="product-detail">
        <div class="product-detail-heading detail-enter">
            <h1>{{ $product->name }}</h1>
        </div>

        <div class="product-detail-hero">
            @include('store.product-media', ['mediaItems' => $mediaItems, 'cover' => $cover])
            <div class="product-detail-order">
                @if ($selectedVariant)
                    <div class="sub-variant-picker">
                        <label for="product-variant">Biến thể</label>
                        <select id="product-variant" name="variant_id" form="product-quote" required>
                            @foreach ($variants as $variant)
                                <option value="{{ $variant->id }}" @selected($selectedVariant->is($variant))
                                    data-price="{{ $variant->priceLabel() }}"
                                    data-sku="{{ $variant->sku ?: '—' }}">{{ $variant->name }}{{ $product->show_stock ? ' · '.$variant->availabilityLabel() : '' }}</option>
                            @endforeach
                        </select>
                    </div>
                @elseif ($product->variants_enabled)
                    <p class="sub-description">Sản phẩm tạm thời chưa có biến thể để chọn.</p>
                @endif
                <p class="sub-detail-price" @if ($selectedVariant) id="variant-price" aria-live="polite" @endif>{{ $product->variants_enabled ? ($selectedVariant?->priceLabel() ?? 'Liên hệ báo giá') : $product->priceLabel() }}
                    @if (! $product->variants_enabled && $product->price_vnd !== null && $product->compare_at_price_vnd > $product->price_vnd)
                        <del class="previous-price">{{ number_format($product->compare_at_price_vnd, 0, ',', '.') }} ₫</del>
                    @endif
                </p>
                @if ($selectedVariant || (! $product->variants_enabled && ($product->sku || $product->show_stock)))
                    <dl class="sub-specs product-detail-facts">
                        @if ($selectedVariant)
                            <dt>Mã biến thể</dt><dd id="variant-sku">{{ $selectedVariant->sku ?: '—' }}</dd>
                        @else
                            @if ($product->sku)<dt>Mã phụ tùng</dt><dd>{{ $product->sku }}</dd>@endif
                            @if ($product->show_stock)<dt>Tồn kho</dt><dd>{{ $product->storefrontStockLabel() }}</dd>@endif
                        @endif
                    </dl>
                @endif
                @if ($errors->has('variant_id') || $errors->has('cart'))
                    <p class="sub-notice sub-notice-error" role="alert">{{ $errors->first('variant_id') ?: $errors->first('cart') }}</p>
                @endif
                <div class="sub-actions">
                    @if (! $product->variants_enabled || $selectedVariant)
                        <form id="product-quote" @unless ($productPreview) method="post" action="{{ route('quote.add', $product->slug) }}" @endunless>
                            @unless ($productPreview)
                                @csrf
                            @endunless
                            <button class="sub-button" @disabled($productPreview)>Thêm vào giỏ báo giá</button>
                        </form>
                    @endif
                    @if ($storePhoneUrls['body'])
                        <a class="sub-button sub-button-secondary" href="{{ $storePhoneUrls['body'] }}">Gọi tư vấn</a>
                    @endif
                </div>
                @if ($showSummary)
                    <p class="sub-description product-detail-summary">{{ $summary }}</p>
                @endif
            </div>
        </div>
        @if ($productBody || $hasSpecs)
            <div @class(['product-detail-lower', 'has-product-columns' => $productBody && $hasSpecs])>
                @if ($productBody)
                    <section class="detail-section" id="thong-tin" aria-labelledby="product-information">
                        <h2 id="product-information">Thông tin chi tiết</h2>
                        <div class="editorial-content">{!! $productBody !!}</div>
                    </section>
                @endif
                @if ($hasSpecs)
                    <section class="detail-section" id="thong-so" aria-labelledby="product-specifications">
                        <h2 id="product-specifications">Thông số kỹ thuật</h2>
                        <dl class="sub-specs product-detail-specs">
                            @if ($product->brand)<dt>Thương hiệu</dt><dd>{{ $product->brand->name }}</dd>@endif
                            @foreach ($specifications as $label => $value)
                                <dt>{{ $label }}</dt><dd>{{ $value }}</dd>
                            @endforeach
                            @if ($product->forkliftModels->isNotEmpty())
                                <dt>Model tương thích</dt><dd>{{ $product->forkliftModels->map(fn ($model) => $model->brand->name.' '.$model->code)->join(', ') }}</dd>
                            @endif
                        </dl>
                    </section>
                @endif
            </div>
        @endif
        @if ($gallery)
            <section class="detail-section product-detail-gallery" id="hinh-anh" aria-labelledby="product-gallery">
                <h2 id="product-gallery">Hình ảnh và video sản phẩm</h2>
                <div class="part-gallery">
                    @foreach ($gallery as $media)
                        @if ($media['is_video'])
                            <video src="{{ $media['url'] }}" controls preload="none" playsinline aria-label="Video {{ $product->name }}"></video>
                        @else
                            <img src="{{ $media['url'] }}" alt="{{ $product->name }}" loading="lazy">
                        @endif
                    @endforeach
                </div>
            </section>
        @endif
    </div>
</div>
@endsection
