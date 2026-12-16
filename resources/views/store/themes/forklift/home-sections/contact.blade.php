<div class="wrap" @if ($homePreview) data-home-block="{{ $section }}" @endif>
<section id="{{ $homeLayout->elementId($section, 'contact') }}" data-home-element="contact" @include('store.home-sections.attributes', ['root' => false])>
<h2><x-store.home-text :$homeLayout :$section field="title" default="Liên hệ tư vấn" :preview="$homePreview" /></h2>
<div class=contactBox>
<div class=advisors>
<h3><x-store.home-text :$homeLayout :$section field="advisors" default="Gọi trực tiếp cho MGA" :preview="$homePreview" /></h3>
<p><x-store.home-text :$homeLayout :$section field="description" default="Chọn nhân viên tư vấn để trao đổi về mã phụ tùng, giá và thời gian giao hàng." :preview="$homePreview" /></p>
<div class=phones data-item-list="phones" data-hide-empty="phones" @if (!$homeLayout->items('phones')) hidden @endif>
@include('store.themes.forklift.home-sections.phone-list')
</div>
<div class=officeContact data-i="pin">
<div>
<strong><x-store.home-text :$homeLayout :$section field="office" default="VĂN PHÒNG GIAO DỊCH" :preview="$homePreview" /></strong>
<p><x-store.home-text :$homeLayout :$section field="address" default="37/6 Khu Phố Tây, Phường Vĩnh Phú, Thị Xã Thuận An, Tỉnh Bình Dương" :preview="$homePreview" /></p>
</div>
</div>
</div>
<form id="{{ $homeLayout->elementId($section, 'inquiry') }}" data-home-element="inquiry" action="{{ route('quote.submit') }}" method=post>
@csrf
<input type=hidden name=reference value="{{ $contactReference }}">
<input type=hidden name=inquiry_only value=1>
<h3><x-store.home-text :$homeLayout :$section field="form" default="Yêu cầu tư vấn" :preview="$homePreview" /></h3>
<label>Họ và tên *<input name=customer_name required maxlength=80 autocomplete=name placeholder="Nguyễn Văn An" pattern=".*\S.*">
</label>
<label>Số điện thoại *<input name=phone type=tel required autocomplete=tel maxlength=20 placeholder="09xx xxx xxx" pattern="[+]?[0-9 .]{9,19}" title="Nhập số điện thoại gồm 9 đến 15 chữ số">
</label>
<label>Địa chỉ<input name=address maxlength=180 autocomplete=street-address placeholder="Địa chỉ giao hàng hoặc bảo trì">
</label>
<label>Nhu cầu<select name=topic>@foreach (array_slice($topics, 0, 5, true) as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach</select>
</label>
<label class=full>Nội dung *<textarea name=message required maxlength=900 rows=4 placeholder="Mã phụ tùng, model xe, số lượng hoặc yêu cầu của bạn…">
</textarea>
</label>
<small class=full>Bấm Liên hệ để xem lại yêu cầu và chọn nhân viên tư vấn. Bản mẫu chưa tự gửi thông tin.</small>
<div class="full actions">
<button class=cta type=submit data-i="phone">LIÊN HỆ</button>
<button type=button id="{{ $homeLayout->elementId($section, 'copyNote') }}" data-home-element="copyNote">Sao chép yêu cầu</button>
</div>
<output class=full aria-live=polite></output>
</form>
</div>
</section>
</div>
