<?php

namespace App\Filament\Resources\ProductResource\Pages;

use App\Filament\Resources\ProductResource;
use App\Models\Product;
use Filament\Resources\Pages\EditRecord;
use Filament\Schemas\Components\Component;

class EditProduct extends EditRecord
{
    use PreviewsProduct;

    protected static string $resource = ProductResource::class;

    protected static ?string $title = 'Chỉnh sửa sản phẩm';

    protected ?bool $hasDatabaseTransactions = true;

    protected function beforeValidate(): void
    {
        Product::query()->whereKey($this->getRecord()->getKey())->lockForUpdate()->firstOrFail();
    }

    public function getHeading(): string
    {
        return $this->getRecord()->name;
    }

    public function getSubheading(): string
    {
        $sku = $this->getRecord()->sku;

        return filled($sku) ? "Chỉnh sửa sản phẩm · SKU {$sku}" : 'Chỉnh sửa sản phẩm';
    }

    public function getFormContentComponent(): Component
    {
        return parent::getFormContentComponent()->extraAttributes([
            'class' => 'product-editor-form',
            'novalidate' => true,
        ]);
    }
}
