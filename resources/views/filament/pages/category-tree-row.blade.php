@php
    use \App\Filament\ActionIcons;

    $canEdit = \App\Filament\Resources\CategoryResource::canEdit($category);
    $isRoot = $category->parent_id === null;
    $hasChildren = $isRoot && $category->children_count > 0;
    $isExpanded = $hasChildren && $category->relationLoaded('children');
    $typeIcon = match (true) {
        ! $isRoot => 'heroicon-o-link',
        $hasChildren => 'heroicon-o-folder-open',
        default => 'heroicon-o-folder',
    };
    $typeLabel = match (true) {
        ! $isRoot => 'Danh mục con',
        $hasChildren => 'Nhóm cha',
        default => 'Danh mục gốc',
    };
    $relationship = match (true) {
        ! $isRoot => 'Danh mục con của '.($parent->name ?? ''),
        $hasChildren => 'Danh mục gốc có '.$category->children_count.' danh mục con',
        default => 'Danh mục gốc',
    };
    $productLink = $category->products_count > 0
        ? 'Có '.$category->products_count.' sản phẩm liên kết trực tiếp.'
        : 'Chưa có sản phẩm liên kết trực tiếp.';
    $typeTooltip = $relationship.'. '.$productLink;
@endphp

<div @class(['category-tree-row', 'category-tree-child' => $category->parent_id !== null]) wire:key="category-{{ $category->id }}"
    @if ($reorderEnabled)
        :data-active="target === {{ $category->id }} && dragged !== {{ $category->id }}"
        x-on:dragover.prevent="target = {{ $category->id }}"
        x-on:drop.prevent="move({{ $category->id }}, 'before')"
    @endif
>
    @if ($reorderEnabled && $canEdit)
        <span class="category-tree-handle" draggable="true" title="Kéo để sắp xếp"
            x-on:dragstart="dragged = {{ $category->id }}; $event.dataTransfer.setData('text/plain', String(dragged)); $event.dataTransfer.effectAllowed = 'move'">
            <x-filament::icon :icon="ActionIcons::DRAG" />
        </span>
    @endif
    @if ($hasChildren)
        <x-filament::icon-button :icon="$isExpanded ? ActionIcons::COLLAPSE : ActionIcons::EXPAND"
            :label="($isExpanded ? 'Thu gọn ' : 'Mở danh mục con của ').$category->name"
            :tooltip="($isExpanded ? 'Thu gọn' : 'Mở').' '.$category->children_count.' danh mục con'"
            class="category-tree-expand" size="sm" color="gray" aria-expanded="{{ $isExpanded ? 'true' : 'false' }}"
            aria-controls="category-children-{{ $category->id }}"
            wire:click="toggleCategory({{ $category->id }})" wire:loading.attr="disabled"
            wire:target="toggleCategory({{ $category->id }})" />
    @endif
    <div class="category-tree-identity">
        <span class="category-tree-type" tabindex="0" role="img" aria-label="{{ $typeTooltip }}"
            x-tooltip="{ content: @js($typeTooltip), theme: $store.theme }">
            <x-filament::icon :icon="$typeIcon" aria-hidden="true" />
        </span>
        <div class="category-tree-title">
            <div>
                <strong><x-menu-label :icon="$category->icon" :image="$category->image_url">{{ $category->name }}</x-menu-label></strong>
                @if ($category->show_on_home || ! $category->show_in_sidebar)
                    <div class="category-tree-placements">
                        @if ($category->show_on_home)<span class="category-tree-label">Trang chủ</span>@endif
                        @unless ($category->show_in_sidebar)<span class="category-tree-label">Ẩn thanh bên</span>@endunless
                    </div>
                @endif
            </div>
            <span class="category-tree-label category-tree-label-type">{{ $typeLabel }}</span>
        </div>
    </div>
    <div class="category-tree-counts">
        <span class="category-tree-label">{{ $category->products_count }} sản phẩm</span>
        @if ($isRoot)
            <span class="category-tree-label">{{ $category->children_count }} danh mục con</span>
        @endif
    </div>
    @if ($canEdit)
        <div @class(['category-tree-actions', 'category-tree-actions-sortable' => $reorderEnabled])>
            @if ($reorderEnabled)
                <x-filament::icon-button class="category-tree-move" :icon="ActionIcons::MOVE" label="Di chuyển"
                    tooltip="Di chuyển" color="gray" wire:click="mountAction('moveCategoryTo', { id: {{ $category->id }} })" />
                @if ($previous)
                    <x-filament::icon-button class="category-tree-up" :icon="ActionIcons::UP" label="Đưa {{ $category->name }} lên"
                        color="gray" wire:click="moveCategory({{ $category->id }}, {{ $previous->id }}, 'before')" />
                @endif
                @if ($next)
                    <x-filament::icon-button class="category-tree-down" :icon="ActionIcons::DOWN" label="Đưa {{ $category->name }} xuống"
                        color="gray" wire:click="moveCategory({{ $category->id }}, {{ $next->id }}, 'after')" />
                @endif
            @endif
            @if ($isRoot)
                <x-filament::icon-button icon="heroicon-o-plus" label="Thêm danh mục con cho {{ $category->name }}"
                    tooltip="Thêm danh mục con" color="gray" tag="a"
                    :href="\App\Filament\Resources\CategoryResource::getUrl('create', ['parent_id' => $category->id])" />
            @endif
            <x-filament::icon-button icon="heroicon-o-arrow-top-right-on-square" label="Xem {{ $category->name }} trên cửa hàng"
                tooltip="Xem trên cửa hàng" color="gray" tag="a" target="_blank" rel="noopener noreferrer"
                :href="rtrim((string) config('app.storefront_url'), '/').'/danh-muc/'.$category->slug" />
            <x-filament::icon-button class="category-tree-quick-edit" :icon="ActionIcons::QUICK_EDIT"
                label="Sửa nhanh {{ $category->name }}" tooltip="Sửa nhanh" color="gray"
                wire:click="mountAction('quickEditCategory', { id: {{ $category->id }} })" />
            <x-filament::button class="category-tree-edit" :icon="ActionIcons::EDIT" color="gray" size="sm" outlined
                aria-label="Chỉnh sửa {{ $category->name }}"
                :href="\App\Filament\Resources\CategoryResource::getUrl('edit', ['record' => $category])" tag="a">
                Chỉnh sửa
            </x-filament::button>
            <x-filament::icon-button icon="heroicon-o-trash" label="Xóa {{ $category->name }}"
                tooltip="Xóa danh mục" color="danger"
                wire:click="mountAction('deleteCategory', { id: {{ $category->id }} })" />
        </div>
    @endif
</div>
