<x-dynamic-component :component="$getFieldWrapperView()" :field="$field">
    <fieldset class="admin-menu-icon-grid">
        <legend class="fi-sr-only">Danh sách biểu tượng</legend>
        @foreach (\App\Storefront\MenuIcons::OPTIONS as $name => [$label])
            <label class="admin-menu-icon-option">
                <input class="fi-sr-only" type="radio" name="{{ $getId() }}" value="{{ $name }}"
                    wire:model="{{ $getStatePath() }}" @checked($getState() === $name)>
                @if ($name === 'none')
                    <x-filament::icon :icon="\Filament\Support\Icons\Heroicon::OutlinedNoSymbol" class="menu-icon" aria-hidden="true" />
                @else
                    <x-menu-icon :$name />
                @endif
                <span>{{ $label }}</span>
            </label>
        @endforeach
    </fieldset>
</x-dynamic-component>
