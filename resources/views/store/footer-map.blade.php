@if ($storeFooter['map_embed_url'] || $storeFooter['map_url'])
    <div class="officeMap">
        <h3>BẢN ĐỒ VĂN PHÒNG</h3>
        @if ($storeFooter['map_embed_url'])
            <iframe title="Bản đồ văn phòng" loading="lazy" allowfullscreen referrerpolicy="no-referrer-when-downgrade"
                src="{{ $storeFooter['map_embed_url'] }}"></iframe>
        @endif
        @if ($storeFooter['map_url'])
            <a class="mapLink" target="_blank" rel="noopener noreferrer" href="{{ $storeFooter['map_url'] }}">Mở Google Maps ↗</a>
        @endif
    </div>
@endif
