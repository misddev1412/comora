@extends('store.subpage')

@section('subpage')
<x-store.breadcrumbs current="Giỏ báo giá" />
<x-store.page-heading title="Giỏ báo giá" />
    @if (session('quote.submitted'))
        <div class="sub-notice" role="status"><strong>Đã nhận yêu cầu</strong><br>Mã tham chiếu <strong>{{ session('quote.submitted') }}</strong></div>
    @endif
    @if ($cartChanged)
        <div class="sub-notice" role="status">Các mặt hàng ngừng hiển thị đã được bỏ khỏi giỏ báo giá.</div>
    @endif
    @if ($errors->any())
        <div class="sub-notice sub-notice-error" role="alert"><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
    @endif
    <div class="sub-quote">
        <section class="sub-panel" aria-labelledby="quote-items">
            <h2 id="quote-items">Phụ tùng đã chọn</h2>
            @forelse ($lines as $key => $line)
                @php
                    $item = $line['product'];
                    $variant = $line['variant'];
                @endphp
                <div class="sub-quote-row">
                    <div class="sub-quote-product">
                        <img src="{{ $item->imageUrl() ?? $storefront->productFallbackUrl() }}" alt="" width="64" height="64" loading="lazy">
                        <div>
                            <a href="{{ route('products.show', ['slug' => $item->slug, 'variant' => $variant?->id]) }}">{{ $item->name }}</a>
                            @if ($variant)
                                <p>{{ $variant->name }}@if ($line['sku']) · {{ $line['sku'] }}@endif</p>
                            @endif
                            <p>{{ \App\Models\Product::formatPrice($line['price']) }}</p>
                            @if ($line['stock_label'])
                                <p>{{ $line['stock_label'] }}</p>
                            @endif
                        </div>
                    </div>
                    <form action="{{ route('quote.update', ['product' => $item->id, 'variant' => $variant?->id]) }}" method="post">
                        @csrf
                        @method('PATCH')
                        <label class="sub-visually-hidden" for="quantity-{{ $key }}">Số lượng {{ $item->name }}{{ $variant ? ' · '.$variant->name : '' }}</label>
                        <input id="quantity-{{ $key }}" name="quantity" type="number" min="1" max="99" value="{{ $line['quantity'] }}" required>
                        <button class="sub-button sub-button-secondary" type="submit">Cập nhật</button>
                        <button class="sub-link" type="submit" name="remove" value="1" formnovalidate>Xóa</button>
                    </form>
                </div>
            @empty
                @unless (session('quote.submitted'))
                    <x-store.empty-state title="Giỏ báo giá đang trống"
                        description="Chọn phụ tùng hoặc gửi yêu cầu tư vấn trực tiếp." />
                @endunless
            @endforelse
            <a class="sub-link" href="{{ route('products.index') }}">← Xem phụ tùng</a>
        </section>
        <section id="yeu-cau" class="sub-panel sub-quote-form">
            <h2>Yêu cầu tư vấn</h2>
            <form action="{{ route('quote.submit') }}" method="post">
                @csrf
                <input type="hidden" name="reference" value="{{ $reference }}">
                <label>Họ và tên <input name="customer_name" autocomplete="name" maxlength="120" value="{{ old('customer_name') }}" required></label>
                <label>Điện thoại <input name="phone" type="tel" autocomplete="tel" maxlength="32" value="{{ old('phone') }}" required></label>
                <label>Email <span>(không bắt buộc)</span><input name="email" type="email" autocomplete="email" maxlength="255" value="{{ old('email') }}"></label>
                <label>Địa chỉ <span>(không bắt buộc)</span><input name="address" autocomplete="street-address" maxlength="255" value="{{ old('address') }}"></label>
                <label>Nhu cầu <select name="topic" required>
                    @foreach ($topics as $value => $label)<option value="{{ $value }}" @selected(old('topic') === $value)>{{ $label }}</option>@endforeach
                </select></label>
                <label>Nội dung <textarea name="message" rows="4" maxlength="3000" @required($lines->isEmpty()) placeholder="Mã phụ tùng, model xe hoặc vấn đề cần hỗ trợ">{{ old('message') }}</textarea></label>
                <button class="sub-button">Gửi yêu cầu <span aria-hidden="true">↗</span></button>
            </form>
        </section>
    </div>
@endsection
