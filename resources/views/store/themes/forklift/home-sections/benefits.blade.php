<div class="wrap" @if ($homePreview) data-home-block="{{ $section }}" @endif>
<section @include('store.home-sections.attributes', ['root' => false])>
<h2><x-store.home-text :$homeLayout :$section field="title" default="Vì sao khách hàng chọn chúng tôi" :preview="$homePreview" /></h2>
<div class=benefits id="{{ $homeLayout->elementId($section, 'benefits') }}" data-home-element="benefits">
<div>
<svg aria-hidden="true" viewBox="0 0 24 24">
<path d="M12 2 3 6v6q0 6 9 10 9-4 9-10V6ZM8 12l3 3 5-6">
</path>
</svg>
<h3><x-store.home-text :$homeLayout :$section field="title-1" default="30+ NĂM KINH NGHIỆM" :preview="$homePreview" /></h3>
<p><x-store.home-text :$homeLayout :$section field="description-1" default="Với hơn 30 năm kinh nghiệm trong ngành, chúng tôi tự hào mang đến dịch vụ chuyên nghiệp và đáng tin cậy." :preview="$homePreview" /></p>
</div>
<div>
<svg aria-hidden="true" viewBox="0 0 24 24">
<path d="M2 16v-6h7L7 3h6l3 9v4M18 3v16h5M7 18a2 2 0 1 1-4 0 2 2 0 1 1 4 0M16 18a3 3 0 1 1-6 0 3 3 0 1 1 6 0M7 18h3M9 10h6">
</path>
</svg>
<h3><x-store.home-text :$homeLayout :$section field="title-2" default="BÀN GIAO XE NHANH NHẤT" :preview="$homePreview" /></h3>
<p><x-store.home-text :$homeLayout :$section field="description-2" default="Quy trình bàn giao xe được tối ưu giúp bạn nhận xe nhanh chóng với thủ tục đơn giản." :preview="$homePreview" /></p>
</div>
<div>
<svg aria-hidden="true" viewBox="0 0 24 24">
<path d="M14 4a6 6 0 0 0-2 6L3 19a2 2 0 0 0 3 3l9-9a6 6 0 0 0 7-8l-4 4-3-1-1-3 3-3Z">
</path>
</svg>
<h3><x-store.home-text :$homeLayout :$section field="title-3" default="BẢO HÀNH TẬN NƠI" :preview="$homePreview" /></h3>
<p><x-store.home-text :$homeLayout :$section field="description-3" default="Đội ngũ kỹ thuật túc trực 24/7 để hỗ trợ bảo hành tại chỗ, giúp xe luôn vận hành ổn định." :preview="$homePreview" /></p>
</div>
<div>
<svg aria-hidden="true" viewBox="0 0 24 24">
<path d="M2 7l10-5 10 5v10l-10 5-10-5ZM2 7l10 5 10-5M12 12v10M7 4.5l10 5">
</path>
</svg>
<h3><x-store.home-text :$homeLayout :$section field="title-4" default="GIÁ CẢ CẠNH TRANH" :preview="$homePreview" /></h3>
<p><x-store.home-text :$homeLayout :$section field="description-4" default="Cam kết mang đến mức giá tốt nhất thị trường cùng nhiều ưu đãi hấp dẫn dành cho doanh nghiệp." :preview="$homePreview" /></p>
</div>
<div>
<svg aria-hidden="true" viewBox="0 0 24 24">
<path d="M9 2h6l.5 3 2 1 3-.5 2 5-2.5 2v1l2 2-3 5-3-1-1 .5-1 3H9l-1-3-2-1-2 .5-2-5 2-2v-2l-2-2 3-5 3 1L9 2ZM16 12a4 4 0 1 1-8 0 4 4 0 1 1 8 0">
</path>
</svg>
<h3><x-store.home-text :$homeLayout :$section field="title-5" default="ĐỘNG CƠ NHẬT BẢN" :preview="$homePreview" /></h3>
<p><x-store.home-text :$homeLayout :$section field="description-5" default="Sử dụng động cơ Nhật Bản chất lượng cao, đảm bảo độ bền và hiệu suất vượt trội." :preview="$homePreview" /></p>
</div>
</div>
</section>
</div>
