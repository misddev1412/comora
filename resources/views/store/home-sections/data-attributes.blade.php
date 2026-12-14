@if ($homePreview ?? false)
    data-home-data="{{ $field }}"
    data-home-data-section="{{ $dataSection ?? $section }}"
    data-home-data-property="{{ $property }}"
    data-home-data-default="{{ $default }}"
@endif
