<section class="hero" @include('store.home-sections.attributes')>
    <img class="hero-image" src="{{ $homeLayout->value($section, 'image', $storefront->option('hero_url', asset('catalog/workshop.webp'))) }}" @include('store.home-sections.data-attributes', ['field' => 'image', 'property' => 'src', 'default' => $storefront->option('hero_url', asset('catalog/workshop.webp'))]) alt="Kỹ thuật viên kiểm tra động cơ xe nâng trong xưởng" width="1440" height="1080" fetchpriority="high">
    <div class="wrap hero-content">
        <h1><x-store.home-text :$homeLayout :$section field="title" :default="$storefront->option('hero_title', 'Phụ tùng xe nâng')" :preview="$homePreview" /><br><em><x-store.home-text :$homeLayout :$section field="accent" :default="$storefront->option('hero_accent', 'chính hãng.')" :preview="$homePreview" /></em></h1>
        <p><x-store.home-text :$homeLayout :$section field="description" :default="$storefront->option('hero_description', 'Tra cứu theo mã phụ tùng hoặc gửi model xe để kỹ thuật viên đối chiếu.')" :preview="$homePreview" /></p>
        <div class="actions">
            <a class="button primary" href="{{ $homeLayout->value($section, 'browse-url', route('products.index')) }}" @include('store.home-sections.data-attributes', ['field' => 'browse-url', 'property' => 'href', 'default' => route('products.index')])><x-store.home-text :$homeLayout :$section field="browse" default="Xem phụ tùng" :preview="$homePreview" /> <span aria-hidden="true">↗</span></a>
            <a class="button light" href="{{ $homeLayout->value($section, 'contact-url', route('quote.show').'#yeu-cau') }}" @include('store.home-sections.data-attributes', ['field' => 'contact-url', 'property' => 'href', 'default' => route('quote.show').'#yeu-cau'])><x-store.home-text :$homeLayout :$section field="contact" default="Liên hệ tư vấn" :preview="$homePreview" /></a>
        </div>
    </div>
</section>
