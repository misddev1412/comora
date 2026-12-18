<x-filament-panels::page>
    <form wire:submit="save" novalidate>
        {{ $this->form }}

        <div class="admin-form-actions">
            <x-filament::button type="submit" :icon="\App\Filament\ActionIcons::SAVE">Lưu thông tin liên hệ</x-filament::button>
        </div>
    </form>
</x-filament-panels::page>
