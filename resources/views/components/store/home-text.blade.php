@props(['homeLayout', 'section', 'field', 'default', 'preview' => false])
<span class="home-editable-text"
    @if ($preview) data-home-text="{{ $field }}" data-home-default="{{ $default }}" @endif
    @if ($color = $homeLayout->color($section, 'colors', $field)) style="--home-field-color:{{ $color }}" @endif
>{{ $homeLayout->text($section, $field, $default) }}</span>
