<section class="wrap home-content-section" @include('store.home-sections.attributes')>
    <h2><x-store.home-text :$homeLayout :$section field="title" default="Giới thiệu" :preview="$homePreview" /></h2>
    <p><x-store.home-text :$homeLayout :$section field="description" default="Thêm nội dung bạn muốn giới thiệu trên trang chủ." :preview="$homePreview" /></p>
</section>
