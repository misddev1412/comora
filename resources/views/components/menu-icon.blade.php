@props(['name' => null])

@if ($name === 'lift')
    <svg {{ $attributes->class('menu-icon') }} data-menu-icon="lift" aria-hidden="true" viewBox="0 0 24 24"
        fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round">
        <path d="M2 16v-6h7L7 3h6l3 9v4M18 3v16h5M7 18a2 2 0 1 1-4 0 2 2 0 0 1 4 0ZM16 18a2 2 0 1 1-4 0 2 2 0 0 1 4 0ZM7 18h5M9 10h6" />
    </svg>
@elseif (is_string($name) && ($icon = \App\Storefront\MenuIcons::OPTIONS[$name][1] ?? null))
    <x-filament::icon :$icon {{ $attributes->class('menu-icon') }} :data-menu-icon="$name" aria-hidden="true" />
@endif
