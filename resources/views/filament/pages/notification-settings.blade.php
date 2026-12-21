<x-filament-panels::page>
    <form wire:submit="save" class="admin-form">
        <p>Chọn nơi nhận từng loại thông báo. Thông báo “Trong admin” hiện ở biểu tượng chuông; email được gửi tới {{ auth()->user()->email }}. Bạn không nhận thông báo về thao tác của chính mình.</p>

        {{ $this->form }}

        <div class="admin-form-actions">
            <x-filament::button type="submit">Lưu</x-filament::button>
        </div>
    </form>
</x-filament-panels::page>
