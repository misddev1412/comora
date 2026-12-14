<x-filament-panels::page>
    <label class="admin-form-field">
        Giao diện cửa hàng
        <x-filament::input.wrapper>
            <x-filament::input.select wire:model.live="theme">
                @foreach (\App\Storefront\Storefront::THEMES as $key => $name)
                    <option value="{{ $key }}">{{ $name }}</option>
                @endforeach
            </x-filament::input.select>
        </x-filament::input.wrapper>
    </label>

    <form wire:submit="save" wire:key="menus-{{ $theme }}" class="admin-form">
        {{ $this->form }}
        <div class="admin-form-actions">
            <x-filament::button :icon="\App\Filament\ActionIcons::RESET" type="button" color="gray" outlined wire:click="resetMenus"
                wire:confirm="Khôi phục menu mặc định của giao diện này?">Khôi phục menu mặc định</x-filament::button>
            <x-filament::button :icon="\App\Filament\ActionIcons::SAVE" type="submit">Lưu menu</x-filament::button>
        </div>
    </form>
</x-filament-panels::page>
