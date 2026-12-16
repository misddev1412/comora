@props(['icon', 'active' => false, 'href' => null])

@php($tag = $href === null ? 'button' : 'a')

<li>
    <{{ $tag }} {{ $attributes->class('admin-section-sidebar-item') }}
        @if ($href === null) type="button" @else href="{{ $href }}" @endif
        @if ($active) aria-current="true" @endif>
        <x-filament::icon :icon="$icon" class="admin-section-sidebar-icon" aria-hidden="true" />
        <span>{{ $slot }}</span>
    </{{ $tag }}>
</li>
