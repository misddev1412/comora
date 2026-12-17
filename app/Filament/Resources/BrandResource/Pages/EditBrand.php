<?php

namespace App\Filament\Resources\BrandResource\Pages;

use App\Filament\Resources\BrandResource;
use App\Models\Brand;
use Filament\Actions\DeleteAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Schemas\Components\Component;

class EditBrand extends EditRecord
{
    protected static string $resource = BrandResource::class;

    protected static ?string $title = 'Chỉnh sửa thương hiệu';

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make()
                ->label('Xóa thương hiệu')
                ->before(function (DeleteAction $action, Brand $record): void {
                    if ($reason = BrandResource::deleteBlockedReason($record)) {
                        Notification::make()
                            ->title('Không thể xóa thương hiệu')
                            ->body($reason)
                            ->danger()
                            ->send();

                        $action->halt();
                    }
                }),
        ];
    }

    public function getHeading(): string
    {
        return $this->getRecord()->name;
    }

    public function getFormContentComponent(): Component
    {
        return parent::getFormContentComponent()->extraAttributes([
            'novalidate' => true,
        ]);
    }
}
