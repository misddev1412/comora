@extends('store.subpage')

@include('store.detail-styles')

@section('subpage')
    <x-store.breadcrumbs current="Tra cứu đơn hàng" />

    <div class="category-detail-hero">
        <div class="category-detail-intro detail-enter">
            <h1>Tra cứu đơn hàng</h1>
            <p class="catalog-intro-copy">Kiểm tra trạng thái bằng mã đơn và số điện thoại đã dùng khi đặt hàng.</p>
        </div>
    </div>

    <div class="order-tracking-layout">
        <section class="quote-detail-form sub-panel" aria-labelledby="tracking-form">
            <h2 id="tracking-form">Thông tin tra cứu</h2>
            <form action="{{ route('orders.lookup') }}" method="post">
                @csrf
                <div>
                    <label for="tracking-number">Mã đơn hàng</label>
                    <input id="tracking-number" name="number" maxlength="100" required>
                    @error('number')<p class="order-tracking-error" role="alert">Vui lòng nhập mã đơn hợp lệ.</p>@enderror
                </div>
                <div>
                    <label for="tracking-phone">Số điện thoại đặt hàng</label>
                    <input id="tracking-phone" name="phone" type="tel" autocomplete="tel" maxlength="50" required>
                    @error('phone')<p class="order-tracking-error" role="alert">Vui lòng nhập số điện thoại hợp lệ.</p>@enderror
                </div>
                <button class="sub-button" type="submit">Tra cứu <span aria-hidden="true">↗</span></button>
            </form>
        </section>

        @if ($result)
            <section class="sub-panel order-tracking-result" aria-labelledby="tracking-result">
                <h2 id="tracking-result">Trạng thái đơn hàng</h2>
                <dl class="sub-specs">
                    <dt>Mã đơn</dt><dd>{{ $result['number'] }}</dd>
                    <dt>Ngày đặt</dt><dd>{{ $result['orderedAt'] }}</dd>
                    <dt>Trạng thái</dt><dd><strong>{{ $result['status'] }}</strong></dd>
                    <dt>Thanh toán</dt><dd>{{ $result['payment'] }}</dd>
                    @if (filled($result['shippingCarrier']))
                        <dt>Đơn vị vận chuyển</dt><dd>{{ $result['shippingCarrier'] }}</dd>
                    @endif
                    @if (filled($result['trackingNumber']))
                        <dt>Mã vận đơn</dt><dd>{{ $result['trackingNumber'] }}</dd>
                    @endif
                </dl>
            </section>
        @else
            <aside class="order-tracking-help">
                @if ($attempted)
                    <h2>Không tìm thấy đơn hàng</h2>
                    <p role="status">Kiểm tra lại mã đơn và số điện thoại đã dùng khi đặt hàng.</p>
                @else
                    <h2>Cần hỗ trợ?</h2>
                    <p>Nếu chưa có mã đơn, liên hệ MGA để được hỗ trợ tra cứu.</p>
                @endif
                @if ($storePhoneUrls['body'])
                    <a class="sub-link" href="{{ $storePhoneUrls['body'] }}">Gọi {{ $storePhones['body'][0]['number'] }}</a>
                @endif
            </aside>
        @endif
    </div>
@endsection
