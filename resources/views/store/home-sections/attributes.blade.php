data-home-section="{{ $section }}"
@if ($homePreview && ($root ?? true)) data-home-block="{{ $section }}" @endif
style="@if ($background = $homeLayout->color($section, 'background'))--home-background:{{ $background }};@endif @if ($color = $homeLayout->color($section, 'color'))--home-section-color:{{ $color }};@endif"
