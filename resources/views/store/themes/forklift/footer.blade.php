<footer>
<div class=wrap>
<div class=foot>
<div class=company>
<div class=identity>
<a href="{{ route('home') }}">
<img src="{{ $storeLogo ?? asset('themes/forklift/logo.png') }}" alt="{{ $storeName }}" class=logo>
</a>
<span>Phụ tùng xe nâng<br>chính hãng</span>
</div>
<p>
<strong>CÔNG TY TNHH MÁY CÔNG NGHIỆP MGA</strong>
</p>
<p class=infoLine data-i="document">
<strong class="footerKey">Mã số thuế:</strong> 0319335970</p>
<p class=infoLine data-i="pin">
<strong class="footerKey">Địa chỉ:</strong> Số 55 đường Phạm Văn Ngôn, Khu tái định cư 1,89ha, Khu phố 7, Phường An Khánh, Thành phố Hồ Chí Minh, Việt Nam</p>
<div class=social>
<a href="https://facebook.com/" aria-label="Facebook" title="Facebook" target="_blank" rel="noopener noreferrer">
<svg viewBox="0 0 24 24" aria-hidden="true">
<path fill="currentColor" stroke="none" d="M22 12a10 10 0 1 0-11.56 9.88v-7H7.9V12h2.54V9.8c0-2.5 1.5-3.9 3.77-3.9 1.1 0 2.24.2 2.24.2v2.45h-1.27c-1.24 0-1.62.77-1.62 1.56V12h2.77l-.44 2.88h-2.33v7A10 10 0 0 0 22 12Z"/>
</svg>
</a>
<a href="https://instagram.com/" aria-label="Instagram" title="Instagram" target="_blank" rel="noopener noreferrer">
<svg viewBox="0 0 24 24" aria-hidden="true">
<rect x="3" y="3" width="18" height="18" rx="5"/>
<circle cx="12" cy="12" r="4.2"/>
<circle cx="17.4" cy="6.6" r=".45"/>
</svg>
</a>
<a href="https://linkedin.com/" aria-label="LinkedIn" title="LinkedIn" target="_blank" rel="noopener noreferrer">
<svg viewBox="0 0 24 24" aria-hidden="true">
<path stroke="none" fill="currentColor" fill-rule="evenodd" d="M4 2h16q2 0 2 2v16q0 2-2 2H4q-2 0-2-2V4q0-2 2-2ZM5 9h3v10H5Zm1.5-4.8a1.75 1.75 0 1 0 0 3.5 1.75 1.75 0 1 0 0-3.5ZM10 9v10h3v-5q0-2.5 1.8-2.5 1.5 0 1.5 2.5v5h3v-5.7q0-4.6-3.5-4.6-2 0-2.9 1.6V9Z"/>
</svg>
</a>
</div>
</div>
<div class=office>
<h3>TRỤ SỞ CHÍNH</h3>
<p class=infoLine data-i="office">
<strong class="footerKey">Văn phòng giao dịch:</strong> 37/6 Khu Phố Tây, Phường Vĩnh Phú, Thị Xã Thuận An, Tỉnh Bình Dương</p>
<div id=numbers @if (!$storePhones['footer']) hidden @endif>
@include('store.themes.forklift.home-sections.phone-list', ['footerPhones' => true, 'phoneItems' => $storePhones['footer']])
</div>
</div>
<div class=officeMap>
<h3>BẢN ĐỒ VĂN PHÒNG</h3>
<iframe title="Bản đồ XE NÂNG MGA tại Thuận An" loading=lazy allowfullscreen referrerpolicy="no-referrer-when-downgrade" src="https://www.google.com/maps/embed?pb=!1m14!1m8!1m3!1d15672.548681720584!2d106.699738!3d10.87717!3m2!1i1024!2i768!4f13.1!3m3!1m2!1s0x31752643a6346cdb%3A0xcae53b6254821669!2sXE%20N%C3%82NG%20MGA!5e0!3m2!1sen!2sus!4v1742381573206!5m2!1sen!2sus">
</iframe>
<a class=mapLink target=_blank rel=noopener href="https://www.google.com/maps?cid=14620157058838828649">Mở Google Maps ↗</a>
</div>
</div>
<div class=legal>© 2026 PhuTungXeNang. All rights reserved.
@foreach ($storeMenus['footer'] as $item)
    <a href="{{ $item['url'] }}"><x-menu-label :icon="$item['icon'] ?? null" :image="$item['image_url'] ?? null">{{ $item['label'] }}</x-menu-label></a>
@endforeach
</div>
</div>
</footer>

@php($dock = $homeLayout->dock())
<div class="dock" data-dock-side="{{ $dock['side'] }}" data-dock-first="{{ $dock['first'] }}"
    style="--dock-offset: {{ (int) $dock['offset'] }}px">
<button type="button" data-back-to-top data-i="arrow-up" aria-label="Về đầu trang" title="Về đầu trang" hidden></button>
@foreach ($dock['first'] === 'phone' ? ['phone', 'cart'] : ['cart', 'phone'] as $icon)
    @if ($icon === 'cart')
        <button data-i="cart" aria-label="Mở giỏ hàng" onclick="basket()">
            <b id="dockCount">{{ array_sum(session('quote.cart', [])) }}</b>
        </button>
    @else
        <button aria-label="Gọi tư vấn" data-i="phone" onclick="consult('Liên hệ tư vấn')"></button>
    @endif
@endforeach
</div>
<template data-body-contacts data-item-list="phones">
@include('store.themes.forklift.home-sections.phone-list', ['phoneItems' => $storePhones['body']])
</template>
<dialog>
<button class=close aria-label="Đóng" onclick="this.parentNode.close()">×</button>
<div id=panel>
</div>
</dialog>
