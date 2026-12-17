<?php

namespace App\Orders;

use App\Models\Order;
use App\Models\OrderActivity;
use App\Models\QuoteRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CreateOrderFromQuote
{
    public const MAX_AMOUNT_VND = 9_999_999_999_999;

    /** @param array<int, mixed> $prices */
    public function create(QuoteRequest $quote, array $prices): Order
    {
        return DB::transaction(function () use ($quote, $prices): Order {
            $quote = QuoteRequest::query()->lockForUpdate()->findOrFail($quote->getKey());

            if ($existing = $quote->order()->first()) {
                return $existing;
            }

            $items = $quote->items()->get();
            if ($items->isEmpty()) {
                throw ValidationException::withMessages(['prices' => 'Yêu cầu cần có ít nhất một mặt hàng.']);
            }

            $subtotal = 0;
            $lines = [];
            foreach ($items as $item) {
                $price = filter_var($prices[$item->id] ?? null, FILTER_VALIDATE_INT, ['options' => [
                    'min_range' => 0,
                    'max_range' => intdiv(self::MAX_AMOUNT_VND - $subtotal, $item->quantity),
                ]]);

                if ($price === false) {
                    throw ValidationException::withMessages([
                        'prices.'.$item->id => 'Kiểm tra đơn giá. Tổng tiền đơn hàng không được vượt quá '.number_format(self::MAX_AMOUNT_VND, 0, ',', '.').' ₫.',
                    ]);
                }

                $lineTotal = $price * $item->quantity;
                $subtotal += $lineTotal;
                $lines[] = $item->only(['product_id', 'product_variant_id', 'product_name', 'variant_name', 'sku', 'quantity']) + [
                    'unit_price_vnd' => $price,
                    'total_vnd' => $lineTotal,
                ];
            }

            $order = $quote->order()->create([
                'number' => 'COM-'.Str::ulid(),
                'customer_name' => $quote->customer_name,
                'phone' => $quote->phone,
                'email' => $quote->email,
                'shipping_address' => $quote->address,
                'notes' => implode("\n", array_filter([
                    filled($quote->message) ? 'Ghi chú khách: '.$quote->message : null,
                    filled($quote->internal_notes) ? 'Ghi chú nội bộ: '.$quote->internal_notes : null,
                    'Chuyển từ báo giá '.$quote->reference,
                ])),
                'subtotal_vnd' => $subtotal,
                'total_vnd' => $subtotal,
                'ordered_at' => now(),
            ]);

            $order->items()->createMany($lines);
            $quote->update(['status' => 'closed']);
            OrderActivity::record($order->refresh(), 'created_from_quote', []);

            return $order;
        }, 3);
    }
}
