<?php

namespace App\Orders;

use App\Models\Order;
use App\Models\Product;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CreateManualOrder
{
    private const MAX_HUNDREDTHS = 999_999_999_999_999;

    public function __construct(private OrderInventory $inventory) {}

    public function create(array $data): Order
    {
        $items = $data['manual_items'] ?? [];
        unset($data['manual_items']);

        if ($items === []) {
            OrderPayment::validate($data);

            return DB::transaction(function () use ($data): Order {
                $order = Order::create($data);

                return $this->inventory->initialize($order, $data['status'] ?? 'pending');
            }, 3);
        }

        $totals = self::totals($items, $data);
        if ($totals === null) {
            throw ValidationException::withMessages(['manual_items' => 'Kiểm tra số lượng, đơn giá và các khoản điều chỉnh. Tổng tiền phải nằm trong giới hạn và không được âm.']);
        }

        $paid = $data['paid_vnd'] ?? 0;
        $total = self::decimal($totals['total']);
        $paymentStatus = OrderPayment::statusForAmounts($paid, $total);

        return DB::transaction(function () use ($data, $items, $totals, $total, $paid, $paymentStatus): Order {
            $products = Product::query()->with('variants')->whereKey(array_unique(array_column($items, 'product_id')))->get()->keyBy('id');
            $lines = [];
            foreach ($items as $item) {
                $product = $products->get($item['product_id'] ?? null);
                $variantId = $item['product_variant_id'] ?? null;
                $variant = $product?->variants->find($variantId);

                if (! $product || ($product->variants_enabled ? ! $variant : filled($variantId))) {
                    throw ValidationException::withMessages(['manual_items' => 'Chọn sản phẩm còn tồn tại và biến thể thuộc đúng sản phẩm.']);
                }

                $lines[] = [
                    'product_id' => $product->id,
                    'product_variant_id' => $variant?->id,
                    'product_name' => $product->name,
                    'variant_name' => $variant?->name,
                    'sku' => $variant ? $variant->sku : $product->sku,
                    'quantity' => (int) $item['quantity'],
                    'unit_price_vnd' => self::decimal(OrderPayment::amount($item['unit_price_vnd'])),
                    'total_vnd' => self::decimal(self::lineTotal($item)),
                ];
            }

            $order = Order::create(array_replace($data, [
                'status' => 'pending',
                'subtotal_vnd' => self::decimal($totals['subtotal']),
                'total_vnd' => $total,
                'paid_vnd' => $paid,
                'payment_status' => $paymentStatus,
            ]));
            $order->items()->createMany($lines);

            return $this->inventory->initialize($order, $data['status'] ?? 'pending');
        }, 3);
    }

    /** @return array{subtotal: int, total: int}|null Amounts in hundredths of VND. */
    public static function totals(array $items, array $adjustments): ?array
    {
        $subtotal = 0;
        foreach ($items as $item) {
            $line = self::lineTotal($item);
            if ($line === null || $line > self::MAX_HUNDREDTHS - $subtotal) {
                return null;
            }
            $subtotal += $line;
        }

        [$discount, $shipping, $tax] = array_map(
            fn (string $key): ?int => OrderPayment::amount($adjustments[$key] ?? 0),
            ['discount_vnd', 'shipping_vnd', 'tax_vnd'],
        );
        if ($discount === null || $shipping === null || $tax === null) {
            return null;
        }

        $total = $subtotal - $discount + $shipping + $tax;

        return $total >= 0 && $total <= self::MAX_HUNDREDTHS ? ['subtotal' => $subtotal, 'total' => $total] : null;
    }

    public static function lineTotal(array $item): ?int
    {
        $price = OrderPayment::amount($item['unit_price_vnd'] ?? null);
        $quantity = filter_var($item['quantity'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 2147483647]]);

        return $price === null || $quantity === false || $price > intdiv(self::MAX_HUNDREDTHS, $quantity) ? null : $price * $quantity;
    }

    public static function decimal(int $hundredths): string
    {
        return sprintf('%d.%02d', intdiv($hundredths, 100), $hundredths % 100);
    }
}
