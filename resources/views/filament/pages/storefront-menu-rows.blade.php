@php
    $ids = array_keys($items);
@endphp

@forelse ($items as $id => $item)
    @php
        $children = $item['children'] ?? [];
        $branch = $active === 'directory' && $depth === 1;
        $open = $expanded[$id] ?? false;
        $previous = $ids[$loop->index - 1] ?? null;
        $next = $ids[$loop->index + 1] ?? null;
        $type = \App\Storefront\StorefrontMenus::TARGETS[$item['link_type']]['label']
            ?? ($item['link_type'] === 'external' ? 'Liên kết ngoài' : 'Đường dẫn');
    @endphp
    <div class="menu-tree-branch" wire:key="menu-row-{{ $id }}">
        <div class="menu-tree-row menu-tree-depth-{{ $depth }}" data-menu-row="{{ $id }}"
            :data-drop="source === {{ $id }} ? null : target === 'before-{{ $id }}' ? 'before' : target === 'after-{{ $id }}' ? 'after' : null"
            x-on:dragover.prevent.stop="target = ($event.clientY < $el.getBoundingClientRect().top + $el.offsetHeight / 2 ? 'before' : 'after') + '-{{ $id }}'"
            x-on:drop.prevent.stop="drop({{ $id }}, target === 'after-{{ $id }}' ? 'after' : 'before')">
            <span class="category-tree-handle menu-tree-handle" draggable="true" title="Kéo để sắp xếp"
                x-on:dragstart="source = {{ $id }}; $event.dataTransfer.setData('text/plain', String(source)); $event.dataTransfer.effectAllowed = 'move'">
                <x-filament::icon :icon="\App\Filament\ActionIcons::DRAG" />
            </span>
            @if ($children !== [])
                <x-admin.action-icon-button :icon="$open ? \App\Filament\ActionIcons::COLLAPSE : \App\Filament\ActionIcons::EXPAND"
                    :label="($open ? 'Thu gọn ' : 'Mở mục con của ').$item['label']" color="gray" size="sm"
                    :aria-expanded="$open ? 'true' : 'false'" aria-controls="menu-items-{{ $id }}"
                    wire:click="toggleBranch({{ $id }})" />
            @endif
            <button type="button" class="menu-tree-name" wire:click="mountAction('menuItem', { id: {{ $id }}, location: '{{ $active }}' })">
                <strong><x-menu-label :icon="$item['icon'] ?? null">{{ $item['label'] }}</x-menu-label></strong>
                <span>{{ $type }}@if ($children !== []) · {{ count($children) }} mục con @endif</span>
            </button>
            <div class="menu-tree-actions">
                @if ($branch)
                    <x-admin.action-icon-button :icon="\App\Filament\ActionIcons::ADD" color="gray" size="sm"
                        :label="'Thêm mục con vào '.$item['label']" tooltip="Thêm mục con"
                        wire:click="mountAction('menuItem', { location: 'directory', parent: {{ $id }} })" />
                @endif
                @if ($active === 'directory' && ($depth === 2 || $children === []))
                    <x-admin.action-icon-button :icon="\App\Filament\ActionIcons::MOVE" color="gray" size="sm"
                        :label="'Chuyển nhóm '.$item['label']" tooltip="Chuyển nhóm"
                        wire:click="mountAction('moveToGroup', { id: {{ $id }} })" />
                @endif
                @if ($previous)
                    <x-admin.action-icon-button :icon="\App\Filament\ActionIcons::UP" color="gray" size="sm"
                        :label="'Đưa '.$item['label'].' lên'" tooltip="Đưa lên" wire:click="moveItem({{ $id }}, {{ $previous }}, 'before')" />
                @endif
                @if ($next)
                    <x-admin.action-icon-button :icon="\App\Filament\ActionIcons::DOWN" color="gray" size="sm"
                        :label="'Đưa '.$item['label'].' xuống'" tooltip="Đưa xuống" wire:click="moveItem({{ $id }}, {{ $next }}, 'after')" />
                @endif
                <x-admin.action-icon-button :icon="\App\Filament\ActionIcons::DELETE" color="gray" size="sm"
                    :label="'Xóa '.$item['label']" tooltip="Xóa mục" wire:click="mountAction('removeItem', { id: {{ $id }} })" />
            </div>
        </div>
        @if ($children !== [])
            <div id="menu-items-{{ $id }}" @if (!$open) hidden @endif>
                @if ($open)
                    @include('filament.pages.storefront-menu-rows', ['items' => $children, 'depth' => $depth + 1])
                @endif
            </div>
        @endif
        @if ($branch)
            <div class="category-tree-drop menu-tree-drop" data-menu-drop="{{ $id }}" x-cloak x-show="source !== null && source !== {{ $id }}"
                :data-active="target === 'inside-{{ $id }}'" x-on:dragover.prevent.stop="target = 'inside-{{ $id }}'"
                x-on:drop.prevent.stop="drop({{ $id }}, 'inside')">Chuyển vào {{ $item['label'] }}</div>
        @endif
    </div>
@empty
    @if ($depth < 2)
        <p class="menu-tree-empty">Chưa có mục menu.</p>
    @endif
@endforelse
