@php
    $multiple = $multiple ?? false;
    $value = $getState();
    $selectedIds = $multiple
        ? (is_array($value) ? array_map('intval', array_filter($value, 'is_numeric')) : [])
        : (is_numeric($value) ? [(int) $value] : []);
    $selectedIds = array_values($selectedIds);
@endphp

<x-dynamic-component :component="$getFieldWrapperView()" :field="$field">
    <div
        x-data="{ selectedName: '', selectedCount: @js(count($selectedIds)), multiple: @js($multiple) }"
        x-on:comora-media-selected.stop="
            const { ids, name } = $event.detail;
            selectedName = name;
            selectedCount = ids.length;
            $wire.$set(@js($getStatePath()), multiple ? ids : ids[0], false)
        "
    >
        <livewire:media-image-grid :selected-ids="$selectedIds" :multiple="$multiple"
            :include-videos="$includeVideos ?? false" :key="$getLivewireKey()" />
        <p class="media-picker-selection" role="status" x-cloak x-show="multiple || selectedName">
            @if ($multiple)
                Đã chọn <strong x-text="selectedCount"></strong> tệp
            @else
                Đã chọn <strong x-text="selectedName"></strong>
            @endif
        </p>
    </div>
</x-dynamic-component>
