@if ($homePreview ?? false)
    @if (isset($item['editor_key']))
        data-sidebar-edit="{{ $item['editor_key'] }}"
        title="Nhấp đúp hoặc nhấn Enter để chỉnh sửa"
    @elseif (($item['link_type'] ?? null) === 'category')
        data-sidebar-category="{{ $item['target_id'] }}"
        title="Nhấp đúp hoặc nhấn Enter để chỉnh sửa"
    @endif
@endif
