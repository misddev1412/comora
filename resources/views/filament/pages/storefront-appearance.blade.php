<x-filament-panels::page>
    @php
        $themes = \App\Storefront\Storefront::THEMES;
        $activeTheme = app(\App\Storefront\Storefront::class)->theme;
    @endphp

    @if ($editingTheme === null)
        <ul class="storefront-theme-grid" aria-label="Giao diện cửa hàng">
            @foreach ([$activeTheme => $themes[$activeTheme]] + $themes as $theme => $name)
                <li>
                    <article @class(['storefront-theme-card', 'storefront-theme-card-active' => $theme === $activeTheme])>
                        @php($editUrl = \App\Filament\Pages\StorefrontAppearance::getUrl(['theme' => $theme]))
                        <button type="button" class="storefront-theme-card-preview" data-media-preview data-media-title="{{ $name }}" aria-label="Phóng to ảnh giao diện {{ $name }}">
                            <img class="storefront-theme-thumbnail" src="{{ asset("themes/admin/storefront-previews/{$theme}.webp") }}"
                                alt="" width="960" height="600" decoding="async">
                            @if ($theme === $activeTheme)
                                <span class="storefront-theme-active storefront-theme-preview-status">
                                    <x-filament::icon icon="heroicon-m-check-circle" />
                                    Đang sử dụng
                                </span>
                            @endif
                        </button>
                        <div class="storefront-theme-card-footer">
                            <div class="storefront-theme-card-copy">
                                <strong>{{ $name }}</strong>
                                @if ($theme !== $activeTheme)
                                    <span class="storefront-theme-inactive">Chưa áp dụng</span>
                                @endif
                            </div>
                            <div class="storefront-theme-card-actions">
                                @if ($theme === $activeTheme)
                                    <x-filament::button tag="a" :icon="\App\Filament\ActionIcons::EDIT"
                                        :href="route('admin.storefront-live.show')" target="_blank" rel="noopener"
                                        aria-label="Live Edit trang chủ (mở thẻ mới)">Live Edit trang chủ</x-filament::button>
                                @endif
                                <x-filament::button tag="a" color="gray" outlined :icon="\App\Filament\ActionIcons::EDIT"
                                    :href="$editUrl" wire:navigate :aria-label="'Cài đặt '.$name">Cài đặt</x-filament::button>
                                <x-filament::button tag="a" color="gray" outlined :icon="\App\Filament\ActionIcons::OPEN"
                                    :href="route('admin.storefront-theme.preview', ['theme' => $theme])" target="_blank" rel="noopener"
                                    :aria-label="'Xem trước '.$name.' (mở thẻ mới)'">Xem trước</x-filament::button>
                            </div>
                        </div>
                    </article>
                </li>
            @endforeach
        </ul>
    @else
        <div class="storefront-appearance-editor" x-data>
            <form x-ref="draftPreview" method="post" target="_blank" rel="noopener" hidden
                action="{{ route('admin.storefront-theme.preview', ['theme' => $editingTheme]) }}">
                @csrf
                <input type="hidden" name="draft" x-ref="draftState">
            </form>

            <div class="storefront-appearance-toolbar" role="group" aria-label="Thao tác giao diện">
                <div class="storefront-appearance-context">
                    <a class="storefront-theme-back" href="{{ \App\Filament\Pages\StorefrontAppearance::getUrl() }}" wire:navigate>
                        <x-filament::icon icon="heroicon-m-arrow-left" />
                        Tất cả giao diện
                    </a>
                    @if ($editingTheme === $activeTheme)
                        <span class="storefront-theme-active">
                            <x-filament::icon icon="heroicon-m-check-circle" />
                            Đang sử dụng
                        </span>
                    @else
                        <span class="storefront-theme-inactive">Chưa áp dụng</span>
                    @endif
                </div>
                <div class="storefront-appearance-toolbar-actions">
                    @if ($editingTheme === $activeTheme)
                        <x-filament::button tag="a" :icon="\App\Filament\ActionIcons::EDIT"
                            :href="route('admin.storefront-live.show')" target="_blank" rel="noopener"
                            aria-label="Live Edit trang chủ (mở thẻ mới)">Live Edit trang chủ</x-filament::button>
                    @endif
                    <x-filament::button type="button" color="gray" outlined :icon="\App\Filament\ActionIcons::OPEN"
                        x-on:click="$refs.draftState.value = JSON.stringify($wire.data); $refs.draftPreview.requestSubmit()"
                        aria-label="Xem trước thay đổi chưa lưu (mở thẻ mới)">Xem trước</x-filament::button>
                </div>
            </div>

            <form wire:submit="save" novalidate class="storefront-appearance-workspace">
                <aside class="storefront-appearance-overview" aria-label="Ảnh giao diện">
                    <button type="button" class="storefront-theme-card-preview" data-media-preview
                        data-media-title="{{ $themes[$editingTheme] }}" aria-label="Phóng to ảnh giao diện">
                        <img class="storefront-theme-thumbnail" src="{{ asset("themes/admin/storefront-previews/{$editingTheme}.webp") }}"
                            alt="" width="960" height="600">
                    </button>
                </aside>

                <div class="storefront-appearance-fields">
                    {{ $this->form }}
                </div>

                <div class="storefront-appearance-actions">
                    <x-filament::button :icon="\App\Filament\ActionIcons::SAVE" type="submit" :color="$editingTheme === $activeTheme ? 'primary' : 'gray'"
                        :outlined="$editingTheme !== $activeTheme">Lưu giao diện</x-filament::button>
                    @if ($editingTheme !== $activeTheme)
                        <x-filament::button :icon="\App\Filament\ActionIcons::SAVE" type="button" wire:click="activate"
                            wire:confirm="Áp dụng giao diện này cho cửa hàng?">Lưu và áp dụng</x-filament::button>
                    @endif
                </div>
            </form>
        </div>
    @endif
</x-filament-panels::page>
