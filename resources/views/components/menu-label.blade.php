@props(['icon' => null, 'image' => null])

<span {{ $attributes->class('menu-icon-label') }}>
    @if (filled($image))
        <img class="menu-label-image" src="{{ $image }}" alt="" width="32" height="32" loading="lazy">
    @else
        <x-menu-icon :name="$icon" />
    @endif
    <span>{{ $slot }}</span>
</span>
