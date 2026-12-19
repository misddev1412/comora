<?php

namespace App\Orders;

use App\Models\Order;
use App\Models\OrderActivity;
use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class OrderInventory
{
    private const FULFILLMENT_STATUSES = ['confirmed', 'processing', 'shipped', 'delivered'];

    public function update(Order $record, array $data, bool $canChangeRefundStatus = true): Order
    {
        return DB::transaction(function () use ($record, $data, $canChangeRefundStatus): Order {
            $order = Order::query()->lockForUpdate()->findOrFail($record->getKey());

            $this->validateTransition($order, $data['status'] ?? $order->status, $canChangeRefundStatus);

            return $this->apply($order, $data);
        }, 3);
    }

    public function initialize(Order $order, string $status): Order
    {
        return $this->apply($order, ['status' => $status], 'created');
    }

    /** @param Collection<int, Order> $records */
    public function updateStatus(Collection $records, string $status, bool $canChangeRefundStatus = true): void
    {
        DB::transaction(function () use ($records, $status, $canChangeRefundStatus): void {
            foreach ($this->lockOrders($records) as $order) {
                $this->validateTransition($order, $status, $canChangeRefundStatus);
                $this->apply($order, ['status' => $status]);
            }
        }, 3);
    }

    /** @param Collection<int, Order> $records */
    public function delete(Collection $records): int
    {
        return DB::transaction(function () use ($records): int {
            $orders = $this->lockOrders($records);
            foreach ($orders as $order) {
                if ($order->stock_deductions !== null) {
                    throw ValidationException::withMessages([
                        'status' => 'Đơn '.$order->number.' đã trừ tồn kho. Hãy hủy đơn hoặc ghi nhận trả hàng để hoàn tồn trước khi xóa.',
                    ]);
                }
                if ($order->paymentEntries()->exists()) {
                    throw ValidationException::withMessages([
                        'status' => 'Đơn '.$order->number.' có giao dịch thanh toán. Hãy giữ đơn để đối soát.',
                    ]);
                }
                OrderActivity::record($order, 'deleted', $order->getRawOriginal());
                $order->delete();
            }

            return $orders->count();
        }, 3);
    }

    private function lockOrders(Collection $records): Collection
    {
        return Order::query()->whereKey($records->modelKeys())->orderBy('id')->lockForUpdate()->get();
    }

    private function validateTransition(Order $order, string $status, bool $canChangeRefundStatus): void
    {
        if ($status === $order->status) {
            return;
        }

        if (! $canChangeRefundStatus && ($status === 'refunded' || $order->status === 'refunded')) {
            $this->fail($order, 'Chỉ quản trị viên được thay đổi trạng thái hoàn tiền.');
        }

        if (! in_array($status, $order->statusOptions(), true)) {
            $from = Order::STATUSES[$order->status] ?? $order->status;
            $to = Order::STATUSES[$status] ?? $status;
            $this->fail($order, 'Không thể chuyển từ “'.$from.'” sang “'.$to.'”.');
        }
    }

    private function apply(Order $order, array $data, string $event = 'updated'): Order
    {
        $before = $event === 'created' ? [] : $order->getRawOriginal();
        $previousStatus = $order->status;
        $order->fill($data);
        if ($event === 'updated' && OrderPayment::changed($before, $order->only(OrderPayment::FIELDS))) {
            if ($order->paymentEntries()->exists()) {
                if (OrderPayment::amount($before['paid_vnd']) !== OrderPayment::amount($order->paid_vnd) || $order->isDirty('payment_status')) {
                    throw ValidationException::withMessages(['total_vnd' => 'Hãy dùng thao tác thu hoặc hoàn tiền để thay đổi số tiền đã thu.']);
                }

                if (OrderPayment::amount($order->paid_vnd) > OrderPayment::amount($order->total_vnd)) {
                    throw ValidationException::withMessages(['total_vnd' => 'Tổng tiền đơn không được thấp hơn số tiền đã thu ròng.']);
                }

                $status = OrderPayment::statusForAmounts($order->paid_vnd, $order->total_vnd);
                if ($before['payment_status'] !== 'refunded' || $status !== 'pending') {
                    $order->payment_status = $status;
                }
            } else {
                OrderPayment::validate($order->only(OrderPayment::FIELDS));
            }
        }
        $status = $order->status;

        if ($status !== $previousStatus && in_array($status, ['cancelled', 'returned'], true) && $order->stock_deductions !== null) {
            $this->restore($order);
            $order->stock_deductions = null;
        } elseif ($order->stock_deductions === null
            && in_array($status, self::FULFILLMENT_STATUSES, true)
            && ! in_array($previousStatus, self::FULFILLMENT_STATUSES, true)) {
            $order->stock_deductions = $this->deduct($order);
        }

        $order->save();

        $recordOrderChange = $event === 'created' || $order->wasChanged(array_keys(OrderActivity::FIELDS));
        $recordDeliveryChange = $event === 'updated' && $order->wasChanged(array_keys(OrderActivity::DELIVERY_FIELDS));

        if ($recordOrderChange || $recordDeliveryChange) {
            $order->refresh();
        }
        if ($recordOrderChange) {
            OrderActivity::record($order, $event, $before);
        }
        if ($recordDeliveryChange) {
            OrderActivity::record($order, OrderActivity::DELIVERY_UPDATED, $before);
        }

        return $order;
    }

    private function deduct(Order $order): ?array
    {
        $items = $order->items()->get();
        $products = $this->lockStock(Product::class, $items->pluck('product_id')->filter()->unique()->values()->all());
        $variants = $this->lockStock(ProductVariant::class, $items->pluck('product_variant_id')->filter()->unique()->values()->all());
        $adjustments = ['products' => [], 'variants' => []];

        foreach ($items as $item) {
            // Imported or manually entered lines without a catalog link are not stock-managed.
            if ($item->product_id === null && $item->product_variant_id === null) {
                continue;
            }

            $product = $products->get($item->product_id);
            $variant = $variants->get($item->product_variant_id);
            if (! $product || ($item->product_variant_id !== null && $variant?->product_id !== $product->id)
                || (! $variant && ($product->variants_enabled || filled($item->variant_name)))) {
                $this->fail($order, 'Không xác định được mặt hàng tồn kho cho '.$item->product_name.'.');
            }

            $bucket = $variant ? 'variants' : 'products';
            $id = ($variant ?? $product)->id;
            $adjustments[$bucket][$id] = ($adjustments[$bucket][$id] ?? 0) + $item->quantity;
        }

        foreach (['products' => $products, 'variants' => $variants] as $bucket => $records) {
            foreach ($adjustments[$bucket] as $id => $quantity) {
                $stock = $records->get($id);
                $label = $stock instanceof ProductVariant ? $products->get($stock->product_id)->name.' · '.$stock->name : $stock->name;
                if ($stock->stock_quantity === null) {
                    $this->fail($order, $label.' chưa có số lượng tồn kho.');
                }
                if ($stock->stock_quantity < $quantity) {
                    $this->fail($order, $label.' chỉ còn '.$stock->stock_quantity.', cần '.$quantity.'.');
                }

                $stock->decrement('stock_quantity', $quantity);
            }
        }

        return array_filter($adjustments) === [] ? null : $adjustments;
    }

    private function restore(Order $order): void
    {
        foreach (['products' => Product::class, 'variants' => ProductVariant::class] as $bucket => $model) {
            $quantities = $order->stock_deductions[$bucket] ?? [];
            foreach ($this->lockStock($model, array_keys($quantities)) as $stock) {
                $quantity = $quantities[$stock->id];
                if ($stock->stock_quantity === null || $stock->stock_quantity > 2147483647 - $quantity) {
                    $this->fail($order, 'Cập nhật số lượng tồn kho của '.$stock->name.' trước khi hoàn tồn.');
                }

                $stock->increment('stock_quantity', $quantity);
            }
        }
    }

    private function lockStock(string $model, array $ids): Collection
    {
        return $model::query()->whereKey($ids)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
    }

    private function fail(Order $order, string $message): never
    {
        throw ValidationException::withMessages(['status' => 'Đơn '.$order->number.'. '.$message]);
    }
}
