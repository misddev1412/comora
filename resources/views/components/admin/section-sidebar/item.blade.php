@props(['icon', 'active' => false])

<li>
    <button {{ $attributes->class('admin-section-sidebar-item') }} type="button"
        @if ($active) aria-current="true" @endif>
        <x-filament::icon :icon="$icon" class="admin-section-sidebar-icon" aria-hidden="true" />
        <span>{{ $slot }}</span>
    </button>
</li>
