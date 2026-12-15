@props(['icon' => null])

<span {{ $attributes->class('menu-icon-label') }}>
    <x-menu-icon :name="$icon" />
    <span>{{ $slot }}</span>
</span>
