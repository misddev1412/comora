<div class="product-preview" x-data="{
    viewport: 'desktop',
    availableWidth: 0,
    observer: null,
    init() {
        this.observer = new ResizeObserver(([entry]) => {
            this.availableWidth = entry.contentRect.width;
        });
        this.observer.observe(this.$refs.stage);
    },
    destroy() {
        this.observer?.disconnect();
    },
    get frameWidth() {
        return this.viewport === 'mobile' ? 390 : 1200;
    },
    get scale() {
        return this.availableWidth ? Math.min(1, this.availableWidth / this.frameWidth) : 1;
    },
}">
    <div class="admin-preview-controls">
        <div role="group" aria-label="Thiết bị xem trước">
            <button type="button" :aria-pressed="viewport === 'desktop'" @click="viewport = 'desktop'">Máy tính</button>
            <button type="button" :aria-pressed="viewport === 'mobile'" @click="viewport = 'mobile'">Điện thoại</button>
        </div>
    </div>
    <div class="admin-preview-stage" x-ref="stage">
        <div class="admin-preview-frame" x-cloak x-show="availableWidth > 0"
            :style="{ width: (frameWidth * scale) + 'px', height: 'min(62dvh, ' + (720 * scale) + 'px)' }">
            <iframe
                class="product-preview-frame"
                :style="{ width: frameWidth + 'px', height: 'min(720px, calc(62dvh / ' + scale + '))', transform: 'scale(' + scale + ')' }"
                title="Bản xem trước trang sản phẩm"
                sandbox="allow-scripts"
                referrerpolicy="no-referrer"
                srcdoc="{{ app(\App\Filament\Forms\ProductPreview::class)->render($draft, $record) }}"
            ></iframe>
        </div>
    </div>
</div>
