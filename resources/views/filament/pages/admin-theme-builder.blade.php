<x-filament-panels::page>
    @php($storefront = app(\App\Storefront\Storefront::class))
    <div class="admin-theme-mode">
        <div>
            <strong>{{ $appearance->followsStorefront ? 'Đang theo giao diện cửa hàng' : 'Đang dùng giao diện quản trị riêng' }}</strong>
            <p>Giao diện cửa hàng hiện tại · {{ \App\Storefront\Storefront::THEMES[$storefront->theme] }}</p>
        </div>
        @unless ($appearance->followsStorefront)
            <x-filament::button type="button" color="gray" outlined wire:click="followStorefront">Dùng giao diện cửa hàng</x-filament::button>
        @endunless
    </div>
    <div class="admin-builder">
        <form wire:submit="save" class="admin-form">
            <div class="admin-form-field-row">
                <label class="admin-form-field">
                    Giao diện quản trị
                    <x-filament::input.wrapper>
                        <x-filament::input.select
                            x-effect="$el.value = String($wire.themeId ?? '')"
                            x-on:change="
                                const next = $event.target.value === '' ? null : Number($event.target.value);
                                if ($wire.hasChanges) {
                                    $event.target.value = String($wire.themeId ?? '');
                                }
                                $wire.switchTheme(next);
                            "
                        >
                            <option value="" @selected($themeId === null)>Tạo giao diện mới</option>
                            @foreach ($themes as $id => $name)<option value="{{ $id }}" @selected($themeId === $id)>{{ $name }}</option>@endforeach
                        </x-filament::input.select>
                    </x-filament::input.wrapper>
                </label>
                @if ($hasChanges)
                    <span role="status" class="admin-form-dirty-indicator">Có thay đổi chưa lưu</span>
                @endif
            </div>
            {{ $this->form }}
            <div class="admin-form-actions">
                @if ($this->deleteThemeAction->isVisible())
                    <div class="admin-form-actions-danger">
                        {{ $this->deleteThemeAction }}
                    </div>
                @endif
                <x-filament::button :icon="\App\Filament\ActionIcons::SAVE" type="submit" color="gray" outlined>Lưu bản nháp</x-filament::button>
                <x-filament::button :icon="\App\Filament\ActionIcons::SAVE" type="button" wire:click="applyTheme">Lưu và áp dụng</x-filament::button>
            </div>
        </form>
        <section
            class="admin-builder-preview"
            aria-labelledby="theme-preview-heading"
            x-data="{
                viewport: 'desktop',
                mode: 'light',
                width: 0,
                frameStatus: 'loading',
                init() {
                    const query = new URLSearchParams(window.location.search)
                    this.viewport = query.get('viewport') === 'mobile' ? 'mobile' : 'desktop'
                    this.mode = query.get('mode') === 'dark' ? 'dark' : 'light'
                    this.$nextTick(() => this.observePreview())
                },
                selectPreview(key, value, defaultValue) {
                    this[key] = value
                    const url = new URL(window.location.href)
                    if (value === defaultValue) url.searchParams.delete(key)
                    else url.searchParams.set(key, value)
                    history.replaceState(history.state, '', url)
                    if (key === 'mode') this.updateFrame()
                },
                observePreview() {
                    const stage = this.$refs.stage
                    const state = this.$refs.state
                    if (!stage?.isConnected || !state) return

                    this.resizeObserver = new ResizeObserver(([entry]) => {
                        this.width = entry.contentRect.width
                    })
                    this.resizeObserver.observe(stage)
                    this.themeObserver = new MutationObserver(() => this.updateFrame())
                    this.themeObserver.observe(state, { attributes: true, attributeFilter: ['data-theme'] })
                    if (this.previewDocument()) this.frameLoaded()
                },
                destroy() {
                    this.resizeObserver?.disconnect()
                    this.themeObserver?.disconnect()
                },
                get frameWidth() { return this.viewport === 'mobile' ? 390 : 1160 },
                frameHeight: 690,
                get scale() { return Math.min(1, this.width / this.frameWidth) },
                previewDocument() {
                    const doc = this.$refs.frame.contentDocument
                    return doc?.body?.hasAttribute('data-admin-theme-preview') ? doc : null
                },
                frameLoaded() {
                    const doc = this.previewDocument()
                    this.frameStatus = doc ? 'ready' : 'failed'
                    if (!doc) return

                    doc.querySelectorAll('.fi-sidebar-nav a, .fi-logo, .fi-user-menu, .fi-global-search').forEach(element => {
                        element.inert = true
                    })
                    this.updateFrame()
                },
                updateFrame() {
                    const doc = this.previewDocument()
                    if (!doc) return

                    const theme = JSON.parse(this.$refs.state.dataset.theme)
                    const root = doc.documentElement
                    root.classList.toggle('dark', this.mode === 'dark')
                    Object.entries(theme.variables).forEach(([name, value]) => {
                        root.style.setProperty('--' + name, value)
                    })
                    Object.entries(theme.primary).forEach(([shade, value]) => {
                        root.style.setProperty('--primary-' + shade, value)
                    })
                    doc.querySelectorAll('.admin-brand').forEach(brand => {
                        brand.querySelector('strong').textContent = theme.brand
                        const image = brand.querySelector('img')
                        const icon = brand.querySelector('span.admin-brand-mark')
                        if (theme.logo) {
                            if (image.getAttribute('src') !== theme.logo) image.setAttribute('src', theme.logo)
                        } else {
                            image.removeAttribute('src')
                        }
                        image.hidden = !theme.logo
                        icon.hidden = !!theme.logo
                    })
                },
            }"
        >
            <div x-ref="state" hidden data-theme="{{ \Illuminate\Support\Js::encode($preview) }}"></div>
            <div class="admin-builder-preview-heading">
                <div>
                    <h2 id="theme-preview-heading">Xem trước trực tiếp</h2>
                    <p>Dữ liệu mẫu · Đang áp dụng {{ $appearance->label() }}</p>
                </div>
                <div class="admin-preview-controls">
                    <div role="group" aria-label="Thiết bị">
                        <button type="button" :aria-pressed="viewport === 'desktop'" @click="selectPreview('viewport', 'desktop', 'desktop')">Máy tính</button>
                        <button type="button" :aria-pressed="viewport === 'mobile'" @click="selectPreview('viewport', 'mobile', 'desktop')">Điện thoại</button>
                    </div>
                    <div role="group" aria-label="Chế độ màu">
                        <button type="button" :aria-pressed="mode === 'light'" @click="selectPreview('mode', 'light', 'light')">Sáng</button>
                        <button type="button" :aria-pressed="mode === 'dark'" @click="selectPreview('mode', 'dark', 'light')">Tối</button>
                    </div>
                </div>
            </div>
            <div class="admin-preview-stage" x-ref="stage">
                <p x-cloak x-show="frameStatus === 'loading'" role="status">Đang tải giao diện mẫu…</p>
                <p x-cloak x-show="frameStatus === 'failed'" role="status">Không tải được giao diện mẫu. Hãy tải lại trang.</p>
                <div class="admin-preview-frame" x-show="frameStatus === 'ready'" x-cloak :style="{ width: (frameWidth * scale) + 'px', height: (frameHeight * scale) + 'px' }">
                    <iframe
                        wire:ignore
                        x-ref="frame"
                        @load="frameLoaded()"
                        :style="{ width: frameWidth + 'px', height: frameHeight + 'px', transform: 'scale(' + scale + ')' }"
                        src="{{ \App\Filament\Pages\AdminThemePreview::getUrl(isAbsolute: false) }}"
                        title="Bản xem trước giao diện quản trị"
                    ></iframe>
                </div>
            </div>
        </section>
    </div>
</x-filament-panels::page>
