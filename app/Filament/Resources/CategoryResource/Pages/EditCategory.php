<?php

namespace App\Filament\Resources\CategoryResource\Pages;

use App\Filament\Resources\CategoryResource;
use App\Models\Category;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Icons\Heroicon;

class EditCategory extends EditRecord
{
    protected static string $resource = CategoryResource::class;

    protected static ?string $title = 'Chỉnh sửa danh mục';

    protected function getHeaderActions(): array
    {
        return [
            Action::make('storefront')
                ->label('Xem trên cửa hàng')
                ->icon(Heroicon::OutlinedArrowUpRight)
                ->color('gray')
                ->outlined()
                ->url(fn (): string => rtrim((string) config('app.storefront_url'), '/').'/danh-muc/'.$this->getRecord()->slug, shouldOpenInNewTab: true),
            DeleteAction::make()
                ->label('Xóa danh mục')
                ->before(function (DeleteAction $action, Category $record): void {
                    if ($reason = CategoryResource::deleteBlockedReason($record)) {
                        Notification::make()
                            ->title('Không thể xóa danh mục')
                            ->body($reason)
                            ->danger()
                            ->send();

                        $action->halt();
                    }
                }),
        ];
    }
}
