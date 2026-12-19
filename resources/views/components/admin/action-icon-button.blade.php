@props([
    'icon',
    'label',
    'tooltip' => null,
    'color' => 'gray',
    'size' => 'sm',
])

<x-filament::icon-button
    :$icon
    :$label
    :tooltip="$tooltip ?? $label"
    :$color
    :$size
    {{ $attributes }}
/>
