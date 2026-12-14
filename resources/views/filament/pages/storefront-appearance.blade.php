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
                        <a class="storefront-theme-card-preview" href="{{ $editUrl }}" wire:navigate aria-label="Chỉnh sửa {{ $name }}">
                            <img class="storefront-theme-thumbnail" src="{{ asset("themes/admin/storefront-previews/{$theme}.webp") }}"
                                alt="" width="960" height="600" decoding="async">
                            @if ($theme === $activeTheme)
                                <span class="storefront-theme-active storefront-theme-preview-status">
                                    <x-filament::icon icon="heroicon-m-check-circle" />
                                    Đang sử dụng
                                </span>
                            @endif
                        </a>
                        <div class="storefront-theme-card-footer">
                            <div class="storefront-theme-card-copy">
                                <strong>{{ $name }}</strong>
                                @if ($theme !== $activeTheme)
                                    <span class="storefront-theme-inactive">Chưa áp dụng</span>
                                @endif
                            </div>
                            <div class="storefront-theme-card-actions">
                                <x-filament::button tag="a" color="gray" outlined icon="heroicon-o-arrow-top-right-on-square"
                                    :href="route('admin.storefront-theme.preview', ['theme' => $theme])" target="_blank"
                                    :aria-label="'Xem trước '.$name.' (mở thẻ mới)'">Xem trước</x-filament::button>
                                <a class="storefront-theme-card-action" href="{{ $editUrl }}" wire:navigate>
                                    Chỉnh sửa
                                    <x-filament::icon icon="heroicon-m-chevron-right" />
                                </a>
                            </div>
                        </div>
                    </article>
                </li>
            @endforeach
        </ul>
    @else
        <div class="storefront-appearance-editor" x-data>
            <a class="storefront-theme-back" href="{{ \App\Filament\Pages\StorefrontAppearance::getUrl() }}" wire:navigate>
                <x-filament::icon icon="heroicon-m-arrow-left" />
                Tất cả giao diện
            </a>
            <form x-ref="draftPreview" method="post" target="_blank" rel="noopener" hidden
                action="{{ route('admin.storefront-theme.preview', ['theme' => $editingTheme]) }}">
                @csrf
                <input type="hidden" name="draft" x-ref="draftState">
            </form>

            <form wire:submit="save" novalidate class="storefront-appearance-workspace">
                <aside class="storefront-appearance-overview" aria-labelledby="storefront-overview-title">
                    <img class="storefront-theme-thumbnail" src="{{ asset("themes/admin/storefront-previews/{$editingTheme}.webp") }}"
                        alt="" width="960" height="600">
                    <div class="storefront-appearance-overview-body">
                        <h2 id="storefront-overview-title">Xem giao diện</h2>
                        @if ($editingTheme === $activeTheme)
                            <span class="storefront-theme-active">
                                <x-filament::icon icon="heroicon-m-check-circle" />
                                Đang sử dụng
                            </span>
                        @else
                            <span class="storefront-theme-inactive">Chưa áp dụng</span>
                        @endif
                        <div class="storefront-appearance-overview-actions">
                            <x-filament::button type="button" color="gray" outlined icon="heroicon-o-arrow-top-right-on-square"
                                x-on:click="$refs.draftState.value = JSON.stringify($wire.data); $refs.draftPreview.requestSubmit()"
                                aria-label="Xem trước thay đổi chưa lưu (mở thẻ mới)">Xem trước</x-filament::button>
                            @if ($editingTheme === $activeTheme)
                                <x-filament::button tag="a" color="gray" outlined icon="heroicon-o-pencil-square"
                                    :href="route('admin.storefront-live.show')" wire:navigate.ignore>
                                    Chỉnh sửa trang chủ
                                </x-filament::button>
                            @endif
                        </div>
                    </div>
                </aside>

                <div class="storefront-appearance-fields">
                    {{ $this->form }}
                </div>

                <div class="storefront-appearance-actions">
                    <x-filament::button type="submit" :color="$editingTheme === $activeTheme ? 'primary' : 'gray'"
                        :outlined="$editingTheme !== $activeTheme">Lưu giao diện</x-filament::button>
                    @if ($editingTheme !== $activeTheme)
                        <x-filament::button type="button" wire:click="activate"
                            wire:confirm="Áp dụng giao diện này cho cửa hàng?">Lưu và áp dụng</x-filament::button>
                    @endif
                </div>
            </form>
        </div>
    @endif
</x-filament-panels::page>
