@if ($preview = $getState())
    <button type="button" class="admin-media-table-thumbnail" data-media-preview="{{ $preview['url'] }}"
        data-media-type="{{ $preview['video'] ? 'video' : 'image' }}" data-media-title="{{ $preview['name'] }}"
        aria-label="{{ $preview['video'] ? 'Phát video' : 'Phóng to ảnh' }} · {{ $preview['name'] }}">
        @if ($preview['video'])
            <x-filament::icon icon="heroicon-o-play-circle" />
        @else
            <img src="{{ $preview['url'] }}" alt="" width="48" height="48" loading="lazy">
        @endif
    </button>
@endif
