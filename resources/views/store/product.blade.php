@extends('store.subpage')

@include('store.detail-styles')

@if ($variants->isNotEmpty())
    @push('store-scripts')
        <script src="{{ asset('catalog/product-variants.js') }}" defer></script>
    @endpush
@endif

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
    $specifications = $product->specifications ?? [];
    $hasSpecs = $product->brand || $specifications || $product->forkliftModels->isNotEmpty();
    $breadcrumbs = ['Phụ tùng' => route('products.index')];
    if ($category) {
        $breadcrumbs[$category->name] = route('categories.show', $category->slug);
    }
@endphp
<x-store.breadcrumbs :links="$breadcrumbs" :current="$product->name" />
    <div class="sub-detail product-detail-hero detail-enter">
        <div class="sub-detail-media">
            <x-store.product-image :src="$image" :alt="$product->name" fetchpriority="high" />
        </div>
        <div class="sub-detail-info product-detail-info">
            @if ($category)
                <a class="sub-kicker" href="{{ route('categories.show', $category->slug) }}">{{ $category->name }}</a>
            @endif
            <h1>{{ $product->name }}</h1>
            @if ($selectedVariant)
                <div class="sub-variant-picker">
                    <label for="product-variant">Biến thể</label>
                    <select id="product-variant" name="variant_id" form="product-quote" required>
                        @foreach ($variants as $variant)
                            <option value="{{ $variant->id }}" @selected($selectedVariant->is($variant))
                                data-price="{{ $variant->priceLabel() }}" data-stock="{{ $variant->stockLabel() }}"
                                data-sku="{{ $variant->sku ?: '—' }}">{{ $variant->name }} · {{ $variant->availabilityLabel() }}</option>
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
            @if ($selectedVariant || (! $product->variants_enabled && ($product->sku || $product->stock_quantity !== null)))
                <dl class="sub-specs product-detail-facts">
                    @if ($selectedVariant)
                        <dt>Mã biến thể</dt><dd id="variant-sku">{{ $selectedVariant->sku ?: '—' }}</dd>
                        <dt>Tồn kho ghi nhận</dt><dd id="variant-stock" aria-live="polite">{{ $selectedVariant->stockLabel() }}</dd>
                    @else
                        @if ($product->sku)<dt>Mã phụ tùng</dt><dd>{{ $product->sku }}</dd>@endif
                        @if ($product->stock_quantity !== null)<dt>Tồn kho ghi nhận</dt><dd>{{ $product->stock_quantity }}</dd>@endif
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
                <a class="sub-button sub-button-secondary" href="tel:+84938302308">Gọi tư vấn</a>
            </div>
            @if ($product->summary || (!$productBody && $product->description))
                <p class="sub-description">{{ $product->summary ?: $product->description }}</p>
            @endif
        </div>
    </div>
    @if ($productBody || $hasSpecs || $gallery)
        <div class="detail-jump" role="navigation" aria-label="Nội dung sản phẩm">
            @if ($productBody)<a href="#thong-tin">Thông tin chi tiết <span aria-hidden="true">↓</span></a>@endif
            @if ($hasSpecs)<a href="#thong-so">Thông số kỹ thuật <span aria-hidden="true">↓</span></a>@endif
            @if ($gallery)<a href="#hinh-anh">Hình ảnh và video <span aria-hidden="true">↓</span></a>@endif
        </div>
    @endif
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
@endsection
