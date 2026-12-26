<?php

namespace App\Inventory;

use App\Models\Product;
use App\Models\StockAdjustment;
use App\Models\User;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class AdjustStock
{
    public const MAX_QUANTITY = 2147483647;

    public const MAX_NOTE_LENGTH = 450;

    public const MOVEMENTS = ['receive' => 'Nhập kho', 'issue' => 'Xuất kho'];

    /** Set the counted quantity. With an `expected` key, only when the quantity on hand still equals it. */
    public function adjust(Product $record, array $data, User $actor): void
    {
        Gate::forUser($actor)->authorize('update', $record);
        $validated = Validator::make($data, [
            'quantity' => ['required', 'integer', 'min:0', 'max:'.self::MAX_QUANTITY],
            'variant_id' => ['nullable', 'integer', 'min:1'],
        ])->validate();
        $reason = self::validateReason($data['reason'] ?? null, 'reason');

        $this->write($record, $validated['variant_id'] ?? null, function (?int $before) use ($data, $validated): int {
            if (array_key_exists('expected', $data) && $data['expected'] !== $before) {
                $label = fn (?int $quantity): string => $quantity === null ? 'chưa kiểm kê' : number_format($quantity, 0, ',', '.');
                throw ValidationException::withMessages(['quantity' => "Tồn kho đã đổi từ {$label($data['expected'])} thành {$label($before)}. Hãy xuất lại file."]);
            }

            return (int) $validated['quantity'];
        }, $reason, $actor);
    }

    /** Add stock to (receive) or remove stock from (issue) the quantity on hand at the time of the write. */
    public function move(Product $record, string $direction, array $data, User $actor): void
    {
        Gate::forUser($actor)->authorize('update', $record);
        $label = self::MOVEMENTS[$direction];
        $validated = Validator::make($data, [
            'quantity' => ['required', 'integer', 'min:1', 'max:'.self::MAX_QUANTITY],
            'variant_id' => ['nullable', 'integer', 'min:1'],
            'note' => ['nullable', 'string', 'max:'.self::MAX_NOTE_LENGTH],
        ])->validate();
        $quantity = (int) $validated['quantity'];
        $note = trim($validated['note'] ?? '');

        $this->write($record, $validated['variant_id'] ?? null, function (?int $before) use ($direction, $quantity): int {
            $message = match (true) {
                $before === null => 'Mặt hàng chưa có số lượng tồn kho. Hãy kiểm kê trước.',
                $direction === 'issue' && $quantity > $before => 'Chỉ còn '.number_format($before, 0, ',', '.').' trong kho.',
                $direction === 'receive' && $quantity > self::MAX_QUANTITY - $before => 'Tồn kho sau khi nhập vượt quá giới hạn cho phép.',
                default => null,
            };
            if ($message !== null) {
                throw ValidationException::withMessages(['quantity' => $message]);
            }

            return $direction === 'receive' ? $before + $quantity : $before - $quantity;
        }, $note === '' ? $label : $label.': '.$note, $actor);
    }

    /** @param Closure(?int): int $target Returns the new quantity from the locked current quantity. */
    private function write(Product $record, ?int $variantId, Closure $target, string $reason, User $actor): void
    {
        DB::transaction(function () use ($record, $variantId, $target, $reason, $actor): void {
            // Order fulfillment also locks the product before locking its variants.
            $product = Product::query()->lockForUpdate()->findOrFail($record->getKey());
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
            $quantity = $target($before);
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
