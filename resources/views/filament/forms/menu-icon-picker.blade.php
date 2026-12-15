@php
    $name = $getState();
    $label = is_string($name) ? (\App\Storefront\MenuIcons::OPTIONS[$name][0] ?? null) : null;
@endphp

<x-dynamic-component :component="$getFieldWrapperView()" :field="$field">
    <div class="admin-menu-icon-picker">
        <x-menu-label :icon="$name">{{ $label ?? \App\Storefront\MenuIcons::OPTIONS['none'][0] }}</x-menu-label>
        {{ $field->getAction('chooseMenuIcon') }}
    </div>
</x-dynamic-component>
