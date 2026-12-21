<x-filament-panels::page>
    <form wire:submit="save" class="admin-form">
        {{ $this->form }}

        <div class="admin-form-actions">
            <x-filament::button type="submit">Lưu</x-filament::button>
        </div>
    </form>
</x-filament-panels::page>
