<x-filament-panels::page>
    <div class="category-tree" x-data="{
        dragged: null,
        target: null,
        move(target, position) {
            if (this.dragged === null) return;
            const id = this.dragged;
            this.dragged = this.target = null;
            $wire.moveCategory(id, target, position);
        },
    }" x-on:dragend="dragged = target = null">
        <p class="category-tree-hint">
            @if ($usesCustomSidebar)
                <strong>Cửa hàng đang dùng cây menu riêng.</strong> Sắp xếp trong <strong>Menu danh mục phụ tùng</strong>.
            @else
                <strong>Menu cửa hàng đang dùng cây danh mục này.</strong> Vào <strong>Sửa nhanh</strong> để bật hoặc tắt từng mục.
            @endif
        </p>
        <div class="category-tree-toolbar">
            <x-filament::input.wrapper>
                <x-filament::input type="search" wire:model.live.debounce.300ms="search" maxlength="120"
                    aria-label="Tìm danh mục" placeholder="Tìm danh mục…" />
            </x-filament::input.wrapper>
            <label>
                Hiển thị
                <select wire:model.live="placement" aria-label="Lọc vị trí hiển thị">
                    <option value="all">Tất cả vị trí</option>
                    <option value="home">Trang chủ</option>
                    <option value="hidden_sidebar">Ẩn thanh bên</option>
                </select>
            </label>
            <label>
                Danh mục gốc mỗi trang
                <select wire:model.live="perPage">
                    @foreach ([10, 15, 25, 50] as $size)
                        <option value="{{ $size }}">{{ $size }}</option>
                    @endforeach
                </select>
            </label>
            <x-admin.action-icon-button icon="heroicon-o-chevron-double-down" label="Mở rộng tất cả" wire:click="expandAll" />
            <x-admin.action-icon-button icon="heroicon-o-chevron-double-up" label="Thu gọn tất cả" wire:click="collapseAll" />
        </div>
        <p class="category-tree-hint">
            {{ $reorderEnabled ? 'Kéo vào một hàng để đổi thứ tự. Thả vào vùng danh mục con để chuyển sang nhóm khác.' : 'Xóa tìm kiếm và bộ lọc để sắp xếp lại danh mục.' }}
        </p>
        @error('tree')
            <p role="alert" class="category-tree-error">{{ $message }}</p>
        @enderror

        @forelse ($roots as $root)
            <section class="category-tree-branch" wire:key="root-{{ $root->id }}" aria-label="{{ $root->name }}">
                @include('filament.pages.category-tree-row', ['category' => $root, 'previous' => $roots->getCollection()->get($loop->index - 1), 'next' => $roots->getCollection()->get($loop->index + 1)])
                <div id="category-children-{{ $root->id }}" @if (! $root->relationLoaded('children')) hidden @endif>
                    @if ($root->relationLoaded('children'))
                        @foreach ($root->children as $child)
                            @include('filament.pages.category-tree-row', ['category' => $child, 'parent' => $root, 'previous' => $root->children->get($loop->index - 1), 'next' => $root->children->get($loop->index + 1)])
                        @endforeach
                    @endif
                </div>
                @if ($reorderEnabled)
                    <div class="category-tree-drop" x-show="dragged !== null && dragged !== {{ $root->id }}" x-cloak
                        :data-active="target === 'inside-{{ $root->id }}'"
                        x-on:dragover.prevent="target = 'inside-{{ $root->id }}'" x-on:drop.prevent="move({{ $root->id }}, 'inside')">
                        Chuyển vào {{ $root->name }}
                    </div>
                @endif
            </section>
        @empty
            <p class="category-tree-hint">Không tìm thấy danh mục.</p>
        @endforelse

        @if ($reorderEnabled)
            <div class="category-tree-drop" x-show="dragged !== null" x-cloak :data-active="target === 'root'"
                x-on:dragover.prevent="target = 'root'" x-on:drop.prevent="move(null, 'root')">
                Chuyển xuống cuối cấp gốc
            </div>
        @endif

        <div class="category-tree-pagination">
            <span>{{ $roots->total() }} danh mục gốc</span>
            @if ($roots->hasPages())
                <nav aria-label="Phân trang danh mục gốc" class="category-tree-toolbar">
                    <x-admin.action-icon-button :icon="\App\Filament\ActionIcons::FIRST" label="Trang đầu" color="gray"
                        wire:click="gotoPage(1)" :disabled="$roots->onFirstPage()" />
                    <x-admin.action-icon-button :icon="\App\Filament\ActionIcons::PREVIOUS" label="Trang trước" color="gray"
                        wire:click="previousPage" :disabled="$roots->onFirstPage()" />
                    <span aria-current="page">Trang {{ $roots->currentPage() }} / {{ $roots->lastPage() }}</span>
                    <x-admin.action-icon-button :icon="\App\Filament\ActionIcons::NEXT" label="Trang sau" color="gray"
                        wire:click="nextPage" :disabled="! $roots->hasMorePages()" />
                    <x-admin.action-icon-button :icon="\App\Filament\ActionIcons::LAST" label="Trang cuối" color="gray"
                        wire:click="gotoPage({{ $roots->lastPage() }})" :disabled="! $roots->hasMorePages()" />
                </nav>
            @endif
        </div>
    </div>
</x-filament-panels::page>
