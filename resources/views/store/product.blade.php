@extends('store.subpage')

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
    $breadcrumbs = ['Phụ tùng' => route('products.index')];
    if ($category) {
        $breadcrumbs[$category->name] = route('categories.show', $category->slug);
    }
@endphp
<x-store.breadcrumbs :links="$breadcrumbs" :current="$product->name" />
    <div class="sub-detail">
        <div class="sub-detail-media">
            <x-store.product-image :src="$image" :alt="$product->name" fetchpriority="high" />
        </div>
        <div class="sub-detail-info">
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
                                data-sku="{{ $variant->sku ?: '—' }}">{{ $variant->name }}</option>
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
            @if ($product->summary || (!$productBody && $product->description))
                <p class="sub-description">{{ $product->summary ?: $product->description }}</p>
            @endif
            <dl class="sub-specs">
                @if ($selectedVariant)
                    <dt>Mã biến thể</dt><dd id="variant-sku">{{ $selectedVariant->sku ?: '—' }}</dd>
                    <dt>Tồn kho ghi nhận</dt><dd id="variant-stock" aria-live="polite">{{ $selectedVariant->stockLabel() }}</dd>
                @elseif (! $product->variants_enabled)
                    @if ($product->sku)<dt>Mã phụ tùng</dt><dd>{{ $product->sku }}</dd>@endif
                    @if ($product->stock_quantity !== null)<dt>Tồn kho ghi nhận</dt><dd>{{ $product->stock_quantity }}</dd>@endif
                @endif
                @if ($product->brand)<dt>Thương hiệu</dt><dd>{{ $product->brand->name }}</dd>@endif
                @foreach ($product->specifications ?? [] as $label => $value)
                    <dt>{{ $label }}</dt><dd>{{ $value }}</dd>
                @endforeach
                @if ($product->forkliftModels->isNotEmpty())
                    <dt>Model tương thích</dt><dd>{{ $product->forkliftModels->map(fn ($model) => $model->brand->name.' '.$model->code)->join(', ') }}</dd>
                @endif
            </dl>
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
        </div>
    </div>
    @if ($productBody)
        <section class="editorial-content sub-editorial">
            <h2>Thông tin chi tiết</h2>
            {!! $productBody !!}
        </section>
    @endif
    @if ($gallery = $product->galleryMedia())
        <section class="sub-editorial">
            <h2>Hình ảnh và video sản phẩm</h2>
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
