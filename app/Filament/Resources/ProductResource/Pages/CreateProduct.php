<?php

namespace App\Filament\Resources\ProductResource\Pages;

use App\Filament\Concerns\GeneratesSlug;
use App\Filament\Resources\ProductResource;
use Filament\Resources\Pages\CreateRecord;
use Filament\Schemas\Components\Component;

class CreateProduct extends CreateRecord
{
    use GeneratesSlug, PreviewsProduct;

    protected static string $resource = ProductResource::class;

    protected static ?string $title = 'Tạo sản phẩm';

    protected ?bool $hasDatabaseTransactions = true;

    protected function slugSource(): string
    {
        return 'name';
    }

    protected function slugFallback(): string
    {
        return 'san-pham';
    }

    public function getFormContentComponent(): Component
    {
        return parent::getFormContentComponent()->extraAttributes([
            'class' => 'product-editor-form',
            'novalidate' => true,
        ]);
    }
}
