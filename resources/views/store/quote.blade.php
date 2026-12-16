@extends('store.subpage')

@include('store.detail-styles')

@section('subpage')
    @php
        $submitted = session('quote.submitted');
        $pricedLines = $lines->whereNotNull('price');
        $pendingPrices = $lines->count() - $pricedLines->count();
    @endphp
    <x-store.breadcrumbs current="Giỏ báo giá" />

    <div class="quote-detail-heading">
        <h1>Giỏ báo giá</h1>
        @if ($lines->isNotEmpty())
            <a class="sub-button quote-detail-jump" href="#yeu-cau">Đến biểu mẫu <span aria-hidden="true">↓</span></a>
        @endif
    </div>

    @if ($cartChanged)
        <div class="sub-notice" role="status">Các mặt hàng ngừng hiển thị đã được bỏ khỏi giỏ báo giá.</div>
    @endif
    @if ($errors->any())
        <div class="sub-notice sub-notice-error quote-detail-errors" role="alert">
            <strong>Vui lòng kiểm tra lại thông tin</strong>
            <ul>
                @foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach
            </ul>
        </div>
    @endif
    <div class="quote-detail-layout detail-enter">
        <section class="quote-detail-items" aria-labelledby="quote-items">
            @if ($submitted)
                <div class="quote-detail-state quote-detail-success" role="status">
                    <h2 @if ($lines->isEmpty()) id="quote-items" @endif>Đã nhận yêu cầu</h2>
                    <p>Mã tham chiếu <strong class="quote-detail-reference">{{ $submitted }}</strong></p>
                    @if ($lines->isEmpty())
                        <a class="sub-button sub-button-secondary" href="{{ route('products.index') }}">Xem phụ tùng <span aria-hidden="true">↗</span></a>
                    @endif
                </div>
            @endif
            @if ($lines->isNotEmpty())
                <div class="quote-detail-items-heading">
                    <h2 id="quote-items">Phụ tùng đã chọn</h2>
                    <span>{{ $lines->count() }} mặt hàng</span>
                </div>
                <ul class="quote-detail-list">
                    @foreach ($lines as $key => $line)
                        @php
                            $item = $line['product'];
                            $variant = $line['variant'];
                        @endphp
                        <li class="quote-detail-line">
                            <div class="quote-detail-photo">
                                <img src="{{ $item->imageUrl() ?? $storefront->productFallbackUrl() }}" alt="" width="96" height="96" loading="lazy">
                            </div>
                            <div class="quote-detail-line-content">
                                <a class="quote-detail-name" href="{{ route('products.show', ['slug' => $item->slug, 'variant' => $variant?->id]) }}">{{ $item->name }}</a>
                                @if ($variant || $line['sku'])
                                    <p>
                                        @if ($variant){{ $variant->name }}@endif
                                        @if ($variant && $line['sku']) <span aria-hidden="true">·</span> @endif
                                        @if ($line['sku']) Mã {{ $line['sku'] }}@endif
                                    </p>
                                @endif
                                <p class="quote-detail-unit-price">
                                    <strong>{{ \App\Models\Product::formatPrice($line['price']) }}</strong>
                                    @if ($line['price'] !== null)<span> / đơn vị</span>@endif
                                </p>
                                @if ($line['stock_label'])<p>{{ $line['stock_label'] }}</p>@endif
                                <form class="quote-detail-quantity" action="{{ route('quote.update', ['product' => $item->id, 'variant' => $variant?->id]) }}" method="post">
                                    @csrf
                                    @method('PATCH')
                                    <label class="sub-visually-hidden" for="quantity-{{ $key }}">Số lượng {{ $item->name }}{{ $variant ? ' · '.$variant->name : '' }}</label>
                                    <input id="quantity-{{ $key }}" name="quantity" type="number" min="1" max="99" value="{{ $line['quantity'] }}" required>
                                    <button class="sub-button sub-button-secondary" type="submit">Cập nhật</button>
                                    <button class="sub-link" type="submit" name="remove" value="1" formnovalidate>Xóa</button>
                                </form>
                            </div>
                        </li>
                    @endforeach
                </ul>
                <div class="quote-detail-estimate">
                    <dl>
                        <dt>Tạm tính</dt>
                        <dd>{{ \App\Models\Product::formatPrice($pricedLines->isEmpty() ? null : $pricedLines->sum(fn (array $line) => $line['price'] * $line['quantity'])) }}</dd>
                    </dl>
                    @if ($pendingPrices > 0 && $pricedLines->isNotEmpty())
                        <p>{{ $pendingPrices }} mặt hàng đang chờ báo giá.</p>
                    @endif
                </div>
                <a class="quote-detail-browse sub-link" href="{{ route('products.index') }}"><span aria-hidden="true">←</span> Xem thêm phụ tùng</a>
            @elseif (! $submitted)
                <div class="quote-detail-state">
                    <h2 id="quote-items">Giỏ báo giá đang trống</h2>
                    <p>Tìm phụ tùng để thêm vào giỏ hoặc gửi yêu cầu tư vấn ngay.</p>
                    <a class="sub-button sub-button-secondary" href="{{ route('products.index') }}">Xem phụ tùng <span aria-hidden="true">↗</span></a>
                </div>
            @endif
        </section>
        <section id="yeu-cau" class="quote-detail-form sub-panel" aria-labelledby="quote-form-title">
            <h2 id="quote-form-title">{{ $lines->isNotEmpty() ? 'Yêu cầu báo giá' : 'Yêu cầu tư vấn' }}</h2>
            <p>Để lại thông tin để MGA liên hệ với bạn.</p>
            <form action="{{ route('quote.submit') }}" method="post">
                @csrf
                <input type="hidden" name="reference" value="{{ $reference }}">
                <div class="quote-detail-fields">
                    <div>
                        <label for="quote-name">Họ và tên</label>
                        <input id="quote-name" name="customer_name" autocomplete="name" maxlength="120" value="{{ old('customer_name') }}" required>
                    </div>
                    <div>
                        <label for="quote-phone">Điện thoại</label>
                        <input id="quote-phone" name="phone" type="tel" autocomplete="tel" maxlength="32" value="{{ old('phone') }}" required>
                    </div>
                    <div class="quote-detail-field-wide">
                        <label for="quote-email">Email <span>(không bắt buộc)</span></label>
                        <input id="quote-email" name="email" type="email" autocomplete="email" maxlength="255" value="{{ old('email') }}">
                    </div>
                    <div class="quote-detail-field-wide">
                        <label for="quote-address">Địa chỉ <span>(không bắt buộc)</span></label>
                        <input id="quote-address" name="address" autocomplete="street-address" maxlength="255" value="{{ old('address') }}">
                    </div>
                    <div class="quote-detail-field-wide">
                        <label for="quote-topic">Nhu cầu</label>
                        <select id="quote-topic" name="topic" required>
                            @foreach ($topics as $value => $label)<option value="{{ $value }}" @selected(old('topic') === $value)>{{ $label }}</option>@endforeach
                        </select>
                    </div>
                    <div class="quote-detail-field-wide">
                        <label for="quote-message">Nội dung @if ($lines->isNotEmpty())<span>(không bắt buộc)</span>@endif</label>
                        <textarea id="quote-message" name="message" rows="4" maxlength="3000" @required($lines->isEmpty()) placeholder="Mã phụ tùng, model xe hoặc vấn đề cần hỗ trợ">{{ old('message') }}</textarea>
                    </div>
                </div>
                <button class="sub-button" type="submit">Gửi yêu cầu <span aria-hidden="true">↗</span></button>
            </form>
        </section>
    </div>
@endsection
