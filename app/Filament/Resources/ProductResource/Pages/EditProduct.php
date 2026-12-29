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

    /** @var array{image_path?: string|null, gallery?: list<string>|null} */
    #[Locked]
    public array $mediaAtLoad = [];

    /** @var array{image_path?: string|null, gallery?: list<string>|null} */
    private array $submittedMedia = [];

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
        $this->mediaAtLoad = $product->only(['image_path', 'gallery']);
    }

    /** Keep pictures that were attached (over SFTP, for example) while this form was open. */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        $this->submittedMedia = ['image_path' => $data['image_path'] ?? null, 'gallery' => array_values($data['gallery'] ?? [])];
        $current = Product::query()->findOrFail($this->getRecord()->getKey(), ['id', 'image_path', 'gallery']);
        $added = array_diff($current->gallery ?? [], $this->mediaAtLoad['gallery'] ?? []);
        $before = $this->mediaAtLoad['image_path'] ?? null;

        if (filled($current->image_path) && $current->image_path !== $before) {
            if ($this->submittedMedia['image_path'] === $before && ! ($data['use_default_cover'] ?? false)) {
                $data['image_path'] = $current->image_path;
            } else {
                array_unshift($added, $current->image_path);
            }
        }
        if ($added !== []) {
            $data['gallery'] = array_values(array_unique([...$this->submittedMedia['gallery'], ...$added]));
        }

        return $data;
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
        $this->mediaAtLoad = $this->submittedMedia;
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
