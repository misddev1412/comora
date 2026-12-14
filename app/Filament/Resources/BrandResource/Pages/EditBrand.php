<?php

namespace App\Filament\Resources\BrandResource\Pages;

use App\Filament\Resources\BrandResource;
use Filament\Resources\Pages\EditRecord;
use Filament\Schemas\Components\Component;

class EditBrand extends EditRecord
{
    protected static string $resource = BrandResource::class;

    protected static ?string $title = 'Chỉnh sửa thương hiệu';

    public function getHeading(): string
    {
        return $this->getRecord()->name;
    }

    public function getFormContentComponent(): Component
    {
        return parent::getFormContentComponent()->extraAttributes([
            'class' => 'product-editor-form',
            'novalidate' => true,
        ]);
    }
}
