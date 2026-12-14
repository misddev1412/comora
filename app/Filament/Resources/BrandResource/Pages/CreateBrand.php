<?php

namespace App\Filament\Resources\BrandResource\Pages;

use App\Filament\Resources\BrandResource;
use Filament\Resources\Pages\CreateRecord;
use Filament\Schemas\Components\Component;

class CreateBrand extends CreateRecord
{
    protected static string $resource = BrandResource::class;

    protected static ?string $title = 'Thêm thương hiệu';

    public function getFormContentComponent(): Component
    {
        return parent::getFormContentComponent()->extraAttributes([
            'class' => 'product-editor-form',
            'novalidate' => true,
        ]);
    }
}
