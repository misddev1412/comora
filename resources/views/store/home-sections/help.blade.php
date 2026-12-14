<section class="wrap support" @include('store.home-sections.attributes')>
    <div>
        <h2><x-store.home-text :$homeLayout :$section field="title" default="Cần tìm đúng mã phụ tùng?" :preview="$homePreview" /></h2>
        <p><x-store.home-text :$homeLayout :$section field="description" default="Gửi mã hiện tại hoặc model trên tem xe để MGA kiểm tra độ tương thích." :preview="$homePreview" /></p>
    </div>
    <a class="button primary" href="{{ $homeLayout->value($section, 'action-url', route('quote.show').'#yeu-cau') }}" @include('store.home-sections.data-attributes', ['field' => 'action-url', 'property' => 'href', 'default' => route('quote.show').'#yeu-cau'])><x-store.home-text :$homeLayout :$section field="action" default="Gửi yêu cầu" :preview="$homePreview" /> <span aria-hidden="true">↗</span></a>
</section>
