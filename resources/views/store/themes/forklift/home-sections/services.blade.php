<div class="wrap" @if ($homePreview) data-home-block="{{ $section }}" @endif>
<div id="{{ $homeLayout->elementId($section, 'service') }}" data-home-element="service" class=services @include('store.home-sections.attributes', ['root' => false])>
<button data-i="gear" onclick="directory()">
<div><x-store.home-text :$homeLayout :$section field="parts" default="Phụ tùng xe nâng" :preview="$homePreview" /><small><x-store.home-text :$homeLayout :$section field="parts-detail" default="Tra cứu theo bộ phận" :preview="$homePreview" /></small>
</div>
<i data-i="arrow">
</i>
</button>
<button data-i="tool" onclick="consult('Dịch vụ bảo trì')">
<div><x-store.home-text :$homeLayout :$section field="repair" default="Dịch vụ bảo trì" :preview="$homePreview" /><small><x-store.home-text :$homeLayout :$section field="repair-detail" default="Đặt lịch kiểm tra và sửa chữa" :preview="$homePreview" /></small>
</div>
<i data-i="arrow">
</i>
</button>
<button data-i="lift" onclick="consult('Cho thuê xe nâng')">
<div><x-store.home-text :$homeLayout :$section field="rental" default="Cho thuê xe nâng" :preview="$homePreview" /><small><x-store.home-text :$homeLayout :$section field="rental-detail" default="Tư vấn tải trọng và thời gian thuê" :preview="$homePreview" /></small>
</div>
<i data-i="arrow">
</i>
</button>
</div>
</div>
