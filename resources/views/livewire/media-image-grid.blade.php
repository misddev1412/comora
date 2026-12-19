@php
    $itemLabel = $includeVideos ? 'tệp' : 'ảnh';
@endphp

<div class="media-picker" x-data="{
    selectedIds: @js($selectedIds),
    multiple: @js($multiple),
    toggleFile(id, name) {
        this.selectedIds = !this.multiple
            ? [id]
            : this.selectedIds.includes(id)
                ? this.selectedIds.filter(selectedId => selectedId !== id)
                : [...this.selectedIds, id];

        this.$dispatch('comora-media-selected', { ids: this.selectedIds, name });
    }
}">
    <div class="media-picker-toolbar">
        <label class="media-picker-search">
            <x-filament::icon icon="heroicon-o-magnifying-glass" />
            <input type="search" wire:model.live.debounce.300ms="search" maxlength="120"
                placeholder="Tìm theo tên {{ $itemLabel }}" aria-label="Tìm theo tên {{ $itemLabel }}" autocomplete="off"
                x-on:keydown.enter.prevent>
        </label>
        <p class="media-picker-count" role="status">{{ number_format($files->total(), 0, ',', '.') }} {{ $itemLabel }}</p>
    </div>

    @if ($files->isNotEmpty())
        <ul class="media-picker-grid" aria-label="{{ $includeVideos ? 'Ảnh và video đã tải lên' : 'Ảnh đã tải lên' }}" wire:loading.class="media-picker-loading">
            @foreach ($files as $file)
                @php
                    $url = $file->publicUrl();
                    $isVideo = isset(\App\Media\MediaStorage::VIDEO_EXTENSIONS[$file->mime_type]);
                    $previewLabel = $isVideo ? 'Xem video' : 'Xem ảnh';
                @endphp

                <li wire:key="media-file-{{ $file->id }}">
                    <div class="media-picker-tile" x-bind:data-selected="selectedIds.includes(@js($file->id))">
                        <button type="button" class="media-picker-preview" data-media-preview="{{ $url }}"
                            data-media-type="{{ $isVideo ? 'video' : 'image' }}" data-media-title="{{ $file->original_name }}"
                            aria-label="{{ $previewLabel }} {{ $file->original_name }}" @disabled(! $url)>
                            <x-filament::icon :icon="$isVideo ? 'heroicon-o-play-circle' : 'heroicon-o-photo'" />
                            @if ($url && ! $isVideo)
                                <img src="{{ $url }}" alt="" loading="lazy" decoding="async" x-on:error="$el.hidden = true">
                            @endif
                        </button>
                        <button type="button" class="media-picker-name" title="{{ $file->original_name }}"
                            aria-pressed="{{ in_array($file->id, $selectedIds, true) ? 'true' : 'false' }}"
                            x-bind:aria-pressed="selectedIds.includes(@js($file->id))"
                            x-on:click="toggleFile(@js($file->id), @js($file->original_name))">{{ $file->original_name }}</button>
                        <span class="media-picker-check" aria-hidden="true"><x-filament::icon icon="heroicon-m-check" /></span>
                    </div>
                </li>
            @endforeach
        </ul>
    @else
        <div class="media-picker-empty">
            <x-filament::icon icon="heroicon-o-photo" />
            @if ($search !== '')
                <strong>Không tìm thấy {{ $itemLabel }}</strong>
                <button type="button" wire:click="$set('search', '')">Xóa tìm kiếm</button>
            @else
                <strong>{{ $includeVideos ? 'Thư viện của bạn chưa có ảnh hoặc video' : 'Thư viện của bạn chưa có ảnh' }}</strong>
                @unless ($includeVideos)
                    <p>Chọn Tải ảnh lên để thêm ảnh đầu tiên.</p>
                @endunless
            @endif
        </div>
    @endif

    @if ($files->hasPages())
        <nav class="media-picker-pagination" aria-label="Phân trang {{ $itemLabel }}">
            <span>{{ $files->firstItem() }}–{{ $files->lastItem() }} / {{ $files->total() }} {{ $itemLabel }}</span>
            <div class="media-picker-pages">
                <x-admin.action-icon-button icon="heroicon-m-chevron-left" label="Trang trước" color="primary" size="md"
                    wire:click="previousPage" wire:loading.attr="disabled" :disabled="$files->onFirstPage()" />
                <span aria-current="page">Trang {{ $files->currentPage() }} / {{ $files->lastPage() }}</span>
                <x-admin.action-icon-button icon="heroicon-m-chevron-right" label="Trang sau" color="primary" size="md"
                    wire:click="nextPage" wire:loading.attr="disabled" :disabled="! $files->hasMorePages()" />
            </div>
        </nav>
    @endif
</div>
