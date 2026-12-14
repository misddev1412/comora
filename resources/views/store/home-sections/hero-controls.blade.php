@if (count($heroImages) > 1)
    <div class="store-hero-controls" data-hero-controls role="group" aria-label="Ảnh bìa trình chiếu" hidden>
        <button type="button" data-hero-step="-1" aria-label="Ảnh trước">‹</button>
        <span data-hero-count aria-live="polite">1 / {{ count($heroImages) }}</span>
        <button type="button" data-hero-step="1" aria-label="Ảnh tiếp theo">›</button>
    </div>
@endif
