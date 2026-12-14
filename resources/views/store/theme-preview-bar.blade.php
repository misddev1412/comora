<aside aria-label="Bản xem trước giao diện"
    style="position:relative;z-index:20;display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:8px 16px;padding:10px 4%;background:#eff4fc;color:#172133;font:600 14px/1.5 system-ui,sans-serif">
    <span>{{ request()->isMethod('post') ? 'Xem trước thay đổi chưa lưu' : 'Xem trước' }} · {{ \App\Storefront\Storefront::THEMES[$storefront->theme] }}</span>
    @if (request()->isMethod('post'))
        <span>Quay lại tab chỉnh sửa để tiếp tục</span>
    @else
        <a href="{{ \App\Filament\Pages\StorefrontAppearance::getUrl(['theme' => $storefront->theme], panel: 'admin') }}"
            data-end-preview style="color:inherit;text-decoration:underline">Về trang chỉnh sửa</a>
    @endif
</aside>
<script>
    document.addEventListener('click', event => {
        const link = event.target.closest('a[href]');
        if (link && !link.hasAttribute('data-end-preview') && !link.getAttribute('href').startsWith('#')) {
            event.preventDefault();
        }
    }, true);

    document.addEventListener('submit', event => {
        event.preventDefault();
        event.stopImmediatePropagation();
    }, true);
</script>
