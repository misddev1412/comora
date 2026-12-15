@props(['label'])

<nav {{ $attributes->class('admin-section-sidebar') }} aria-label="{{ $label }}">
    <div class="admin-section-sidebar-label" aria-hidden="true">{{ $label }}</div>
    <ul class="admin-section-sidebar-list">
        {{ $slot }}
    </ul>
</nav>
