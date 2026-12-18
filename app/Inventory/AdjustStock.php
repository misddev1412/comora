<?php

namespace App\Inventory;

use App\Models\Product;
use App\Models\StockAdjustment;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class AdjustStock
{
    public const MAX_QUANTITY = 2147483647;

    public function adjust(Product $record, array $data, User $actor): void
    {
        Gate::forUser($actor)->authorize('update', $record);
        $validated = Validator::make($data, [
            'quantity' => ['required', 'integer', 'min:0', 'max:'.self::MAX_QUANTITY],
            'variant_id' => ['nullable', 'integer', 'min:1'],
        ])->validate();
        $reason = self::validateReason($data['reason'] ?? null, 'reason');

        DB::transaction(function () use ($record, $validated, $reason, $actor): void {
            // Order fulfillment also locks the product before locking its variants.
            $product = Product::query()->lockForUpdate()->findOrFail($record->getKey());
            $variantId = $validated['variant_id'] ?? null;
            if ($product->variants_enabled) {
                $stock = $variantId === null ? null : $product->variants()->whereKey($variantId)->lockForUpdate()->first();
                if ($stock === null) {
                    throw ValidationException::withMessages(['variant_id' => 'Chọn biến thể thuộc sản phẩm này.']);
                }
            } else {
                if ($variantId !== null) {
                    throw ValidationException::withMessages(['quantity' => 'Sản phẩm đang quản lý tồn kho ở cấp sản phẩm. Hãy mở lại thao tác.']);
                }
                $stock = $product;
            }

            $before = $stock->stock_quantity;
            $quantity = (int) $validated['quantity'];
            if ($before === $quantity) {
                throw ValidationException::withMessages(['quantity' => 'Số lượng sau điều chỉnh phải khác tồn kho hiện tại.']);
            }

            $stock->update(['stock_quantity' => $quantity]);
            StockAdjustment::record($product, $stock, $before, $reason, $actor);
        }, 3);
    }

    public static function validateReason(mixed $value, string $field): string
    {
        $reason = is_string($value) ? trim($value) : '';
        if ($reason === '' || mb_strlen($reason) > 500) {
            throw ValidationException::withMessages([$field => 'Nhập lý do điều chỉnh, tối đa 500 ký tự.']);
        }

        return $reason;
    }
}
