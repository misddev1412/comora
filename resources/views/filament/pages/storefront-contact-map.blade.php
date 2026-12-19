<div class="contact-map">
    @if ($map['map_embed_url'])
        <iframe
            src="{{ $map['map_embed_url'] }}"
            title="Bản đồ Google Maps của cửa hàng"
            loading="lazy"
            referrerpolicy="strict-origin-when-cross-origin"
            allowfullscreen
        ></iframe>
    @else
        <p class="contact-preview-muted">{{ $map['show_map'] ? 'Thêm địa chỉ hoặc URL bản đồ nhúng để xem trước.' : 'Bản đồ đang tắt.' }}</p>
    @endif

    @if ($map['map_url'])
        <a href="{{ $map['map_url'] }}" target="_blank" rel="noopener noreferrer">Mở Google Maps ↗</a>
    @endif
</div>
