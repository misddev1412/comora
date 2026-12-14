<div @class(['product-media-empty', 'product-media-empty--tile' => $tile ?? false])>
    <x-filament::icon :icon="\Filament\Support\Icons\Heroicon::OutlinedPhoto" />
    <span>{{ ($tile ?? false) ? 'Chưa có bản xem trước' : 'Chưa có ảnh hoặc video bổ sung' }}</span>
</div>
