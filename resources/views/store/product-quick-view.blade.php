<dialog class="product-quick-dialog" data-product-quick-dialog aria-labelledby="product-quick-title">
    <button class="product-quick-close" type="button" data-quick-close aria-label="Đóng xem nhanh" autofocus>×</button>
    <div class="product-quick-photo" data-quick-photo></div>
    <div class="product-quick-copy">
        <p data-quick-category></p>
        <h2 id="product-quick-title"></h2>
        <p data-quick-sku></p>
        <p data-quick-availability></p>
        <strong data-quick-price></strong>
        <a href="{{ route('products.index') }}" data-quick-detail>Xem chi tiết</a>
    </div>
</dialog>
<script src="{{ asset('catalog/product-quick-view.js') }}?v={{ sha1_file(public_path('catalog/product-quick-view.js')) }}" defer></script>
