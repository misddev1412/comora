<section class="wideHelp" aria-label="Tư vấn chọn phụ tùng" @include('store.home-sections.attributes')>
<div class="wrap">
<label><x-store.home-text :$homeLayout :$section field="label" default="MGA FORKLIFT" :preview="$homePreview" /></label>
<h2><x-store.home-text :$homeLayout :$section field="title" default="Cần tìm đúng mã phụ tùng?" :preview="$homePreview" /></h2>
<p><x-store.home-text :$homeLayout :$section field="description" default="Chuẩn bị ảnh tem xe hoặc mã linh kiện để đội ngũ MGA đối chiếu và báo giá." :preview="$homePreview" /></p>
<button class=cta data-i="phone" onclick="consult('Tư vấn chọn phụ tùng')"><x-store.home-text :$homeLayout :$section field="action" default="Liên hệ tư vấn" :preview="$homePreview" /></button>
</div>
</section>
