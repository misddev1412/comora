<?php

namespace App\Filament\Resources\ProductResource\Pages;

use App\Filament\Resources\ProductResource;
use App\Inventory\AdjustStock;
use App\Models\Product;
use App\Models\StockAdjustment;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Facades\Filament;
use Filament\Resources\Pages\EditRecord;
use Filament\Schemas\Components\Component;
use Filament\Support\Icons\Heroicon;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;

class EditProduct extends EditRecord
{
    use PreviewsProduct;

    protected static string $resource = ProductResource::class;

    protected static ?string $title = 'Chỉnh sửa sản phẩm';

    protected ?bool $hasDatabaseTransactions = true;

    #[Locked]
    public array $stockAtLoad = [];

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

    protected function afterFill(): void
    {
        $product = $this->getRecord();
        $this->stockAtLoad = $this->stockQuantities($product);
    }

    protected function beforeValidate(): void
    {
        $product = Product::query()->whereKey($this->getRecord()->getKey())->lockForUpdate()->firstOrFail();
        $product->load(['variants' => fn ($query) => $query->orderBy('product_variants.id')->lockForUpdate()]);

        if ($this->stockQuantities($product) !== $this->stockAtLoad) {
            throw ValidationException::withMessages(['data.stock_reason' => 'Tồn kho hoặc biến thể đã thay đổi. Hãy tải lại sản phẩm trước khi lưu.']);
        }
    }

    protected function afterSave(): void
    {
        $product = $this->getRecord()->refresh()->load('variants');
        $current = $this->stockQuantities($product);
        $actor = Filament::auth()->user();
        abort_unless($actor instanceof User, 403);

        foreach ([$product, ...$product->variants] as $stock) {
            $key = $stock instanceof Product ? 'product' : 'variant-'.$stock->id;
            $before = $this->stockAtLoad[$key] ?? null;
            if ($before !== $stock->stock_quantity) {
                $reason = AdjustStock::validateReason($this->data['stock_reason'] ?? null, 'data.stock_reason');
                StockAdjustment::record($product, $stock, $before, $reason, $actor);
            }
        }

        $this->stockAtLoad = $current;
        $this->data['stock_reason'] = null;
    }

    private function stockQuantities(Product $product): array
    {
        return ['product' => $product->stock_quantity] + $product->variants
            ->mapWithKeys(fn ($variant): array => ['variant-'.$variant->id => $variant->stock_quantity])
            ->sortKeys()->all();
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
