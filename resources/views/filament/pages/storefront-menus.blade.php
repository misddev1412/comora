@php
    use App\Filament\ActionIcons;
    use App\Storefront\Storefront;
    use App\Storefront\StorefrontMenus;
    use Filament\Support\Icons\Heroicon;

    $locations = [
        'directory' => ['Danh mục phụ tùng', Heroicon::OutlinedFolderOpen],
        'header' => ['Thanh điều hướng', Heroicon::OutlinedBars3],
        'footer' => ['Chân trang', Heroicon::OutlinedRectangleStack],
    ];
    $active = array_key_exists($location, $locations) ? $location : 'directory';
@endphp

<x-filament-panels::page>
    <div class="menu-editor" x-data="{
        source: null,
        target: null,
        drop(id, position) {
            if (this.source === null) return;
            const source = this.source;
            this.source = this.target = null;
            $wire.moveItem(source, id, position);
        }
    }" x-on:dragend="source = target = null">
        <div class="menu-editor-toolbar">
            <label class="menu-editor-theme">
                Giao diện
                <x-filament::input.wrapper>
                    <x-filament::input.select
                        x-on:change="
                            if (!$wire.hasChanges || confirm('Bỏ các thay đổi chưa lưu và chuyển giao diện?')) {
                                $wire.set('theme', $event.target.value);
                            } else {
                                $event.target.value = $wire.theme;
                            }
                        ">
                        @foreach (Storefront::THEMES as $key => $name)
                            <option value="{{ $key }}" @selected($theme === $key)>{{ $name }}</option>
                        @endforeach
                    </x-filament::input.select>
                </x-filament::input.wrapper>
            </label>
            <div class="menu-editor-save">
                @if ($hasChanges)
                    <span role="status">Có thay đổi chưa lưu</span>
                @endif
                <x-filament::button tag="a" :href="route('admin.storefront-theme.preview', $theme)" target="_blank" rel="noopener"
                    :icon="ActionIcons::OPEN" color="gray" outlined>Xem giao diện</x-filament::button>
                <x-filament::button :icon="ActionIcons::RESET" color="gray" outlined
                    wire:click="resetMenus" wire:confirm="Khôi phục menu mặc định của giao diện này?">
                    Khôi phục mặc định
                </x-filament::button>
                <x-filament::button :icon="ActionIcons::SAVE" wire:click="save" wire:loading.attr="disabled">
                    Lưu menu
                </x-filament::button>
            </div>
        </div>

        @error('menu')
            <p role="alert" class="category-tree-error">{{ $message }}</p>
        @enderror

        <x-admin.section-workspace wire:key="menus-{{ $theme }}">
            <x-slot:sidebar>
                <x-admin.section-sidebar label="Vị trí menu">
                    @foreach ($locations as $key => [$title, $icon])
                        <x-admin.section-sidebar.item :$icon :active="$active === $key"
                            :href="\App\Filament\Pages\ManageStorefrontMenus::getUrl(['theme' => $theme, 'location' => $key])"
                            aria-controls="category-sidebar"
                            data-location="{{ $key }}"
                            x-on:click="
                                if (!$event.ctrlKey && !$event.metaKey && !$event.shiftKey && !$event.altKey) {
                                    $event.preventDefault();
                                    $wire.set('location', $el.dataset.location);
                                }
                            ">
                            {{ $title }}
                        </x-admin.section-sidebar.item>
                    @endforeach
                </x-admin.section-sidebar>
            </x-slot:sidebar>

            <section class="menu-editor-tree" id="category-sidebar" aria-labelledby="menu-location-title" wire:key="location-{{ $theme }}-{{ $active }}">
                <div class="menu-editor-heading">
                    <div>
                        <h2 id="menu-location-title">{{ $locations[$active][0] }}</h2>
                        <p>Kéo tay nắm để sắp xếp. Chọn tên mục để sửa liên kết.</p>
                    </div>
                    <x-filament::button :icon="ActionIcons::ADD" color="gray" outlined
                        wire:click="mountAction('menuItem', { location: '{{ $active }}' })">
                        Thêm mục
                    </x-filament::button>
                </div>

                @if ($active === 'directory')
                    <div class="menu-tree-row menu-tree-root" data-menu-row="0">
                        <x-filament::icon-button :icon="$expanded[0] ? ActionIcons::COLLAPSE : ActionIcons::EXPAND"
                            :label="$expanded[0] ? 'Thu gọn cây danh mục' : 'Mở cây danh mục'" color="gray"
                            :aria-expanded="$expanded[0] ? 'true' : 'false'" aria-controls="menu-directory-items" wire:click="toggleBranch(0)" />
                        <button type="button" class="menu-tree-name" wire:click="mountAction('directorySettings')">
                            <strong><x-menu-label :icon="$draft['directory']['icon'] ?? null">{{ $draft['directory']['label'] }}</x-menu-label></strong>
                            <span>{{ StorefrontMenus::PLACEMENTS[$draft['directory']['placement']] }}</span>
                        </button>
                        <x-filament::button :icon="ActionIcons::EDIT" color="gray" size="sm" outlined
                            wire:click="mountAction('directorySettings')">Bố trí</x-filament::button>
                    </div>
                    <div id="menu-directory-items" @if (!$expanded[0]) hidden @endif>
                        @if ($expanded[0])
                            @include('filament.pages.storefront-menu-rows', ['items' => $draft['directory']['children'], 'depth' => 1])
                        @endif
                    </div>
                    <div class="category-tree-drop menu-tree-drop" data-menu-drop="0" x-cloak x-show="source !== null"
                        :data-active="target === 'inside-0'" x-on:dragover.prevent="target = 'inside-0'"
                        x-on:drop.prevent.stop="drop(0, 'inside')">Chuyển về cấp đầu của danh mục</div>
                @else
                    @include('filament.pages.storefront-menu-rows', ['items' => $draft[$active], 'depth' => 0])
                @endif
            </section>
        </x-admin.section-workspace>
    </div>
</x-filament-panels::page>
