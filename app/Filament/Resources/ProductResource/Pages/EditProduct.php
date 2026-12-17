<?php

namespace App\Filament\Resources\ProductResource\Pages;

use App\Filament\Resources\ProductResource;
use App\Models\Product;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Filament\Schemas\Components\Component;
use Filament\Support\Icons\Heroicon;

class EditProduct extends EditRecord
{
    use PreviewsProduct;

    protected static string $resource = ProductResource::class;

    protected static ?string $title = 'Chỉnh sửa sản phẩm';

    protected ?bool $hasDatabaseTransactions = true;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('storefront')
                ->label('Xem trên cửa hàng')
                ->icon(Heroicon::OutlinedArrowUpRight)
                ->color('gray')
                ->outlined()
                ->url(fn (): string => rtrim((string) config('app.storefront_url'), '/').'/san-pham/'.$this->getRecord()->slug, shouldOpenInNewTab: true),
            DeleteAction::make()->label('Xóa sản phẩm'),
        ];
    }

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
