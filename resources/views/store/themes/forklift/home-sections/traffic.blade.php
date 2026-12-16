<div class="wrap" @if ($homePreview) data-home-block="{{ $section }}" @endif>
<section class=traffic aria-label="Thống kê truy cập website" @include('store.home-sections.attributes', ['root' => false])>
<div class=trafficTitle>
<h2><x-store.home-text :$homeLayout :$section field="title" default="Thống kê truy cập website" :preview="$homePreview" /></h2>
</div>
<div class=metrics>
<div data-i="visitors">
<div>
<small>Tổng lượt truy cập</small>
<strong data-storefront-visit="total">{{ number_format($visitStatistics['total'], 0, ',', '.') }}</strong>
</div>
</div>
<div data-i="chart">
<div>
<small>Lượt truy cập 7 ngày qua</small>
<strong data-storefront-visit="weekly">{{ number_format($visitStatistics['weekly'], 0, ',', '.') }}</strong>
</div>
</div>
<div data-i="eye">
<div>
<small>Đang online <span class="traffic-period">(hoạt động trong 5 phút qua)</span></small>
<strong data-storefront-visit="online">{{ number_format($visitStatistics['online'], 0, ',', '.') }}</strong>
</div>
</div>
</div>
</section>
</div>
