<div @class(['category-tree-row', 'category-tree-child' => $category->parent_id !== null]) wire:key="category-{{ $category->id }}"
    @if ($reorderEnabled)
        :data-active="target === {{ $category->id }} && dragged !== {{ $category->id }}"
        x-on:dragover.prevent="target = {{ $category->id }}"
        x-on:drop.prevent="move({{ $category->id }}, 'before')"
    @endif
>
    @if ($reorderEnabled && \App\Filament\Resources\CategoryResource::canEdit($category))
        <span class="category-tree-handle" draggable="true" title="Kéo để sắp xếp"
            x-on:dragstart="dragged = {{ $category->id }}; $event.dataTransfer.setData('text/plain', String(dragged)); $event.dataTransfer.effectAllowed = 'move'">
            <x-filament::icon icon="heroicon-o-arrows-up-down" />
        </span>
    @endif
    <div class="category-tree-name">
        <strong>{{ $category->name }}</strong>
        <span>{{ $category->products_count }} sản phẩm</span>
    </div>
    @if (\App\Filament\Resources\CategoryResource::canEdit($category))
        @if ($reorderEnabled)
            {{ ($this->getAction('moveCategoryTo'))(['id' => $category->id]) }}
            @if ($previous)
                <x-filament::icon-button icon="heroicon-m-chevron-up" label="Đưa {{ $category->name }} lên"
                    color="gray" wire:click="moveCategory({{ $category->id }}, {{ $previous->id }}, 'before')" />
            @endif
            @if ($next)
                <x-filament::icon-button icon="heroicon-m-chevron-down" label="Đưa {{ $category->name }} xuống"
                    color="gray" wire:click="moveCategory({{ $category->id }}, {{ $next->id }}, 'after')" />
            @endif
        @endif
        <x-filament::button size="sm" color="gray"
            :href="\App\Filament\Resources\CategoryResource::getUrl('edit', ['record' => $category])" tag="a">
            Chỉnh sửa
        </x-filament::button>
    @endif
</div>
