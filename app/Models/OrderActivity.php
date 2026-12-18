<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

class OrderActivity extends Model
{
    public const FIELDS = [
        'status' => 'Trạng thái đơn',
        'payment_status' => 'Trạng thái thanh toán',
        'paid_vnd' => 'Số tiền đã thu',
        'total_vnd' => 'Tổng tiền đơn',
        'shipping_carrier' => 'Đơn vị vận chuyển',
        'tracking_number' => 'Mã vận đơn',
    ];

    public const DELIVERY_FIELDS = [
        'phone' => 'Số điện thoại',
        'shipping_address' => 'Địa chỉ giao hàng',
    ];

    public const DELIVERY_UPDATED = 'delivery_updated';

    public const EVENTS = [
        'created' => 'Tạo đơn hàng',
        'created_from_quote' => 'Tạo đơn từ báo giá',
        'updated' => 'Cập nhật đơn hàng',
        self::DELIVERY_UPDATED => 'Sửa thông tin giao hàng',
        'payment_recorded' => 'Ghi nhận thanh toán',
        'refund_recorded' => 'Ghi nhận hoàn tiền',
        'deleted' => 'Xóa đơn hàng',
    ];

    public const UPDATED_AT = null;

    protected $fillable = ['actor_id', 'actor_name', 'order_number', 'event', 'changes'];

    protected function casts(): array
    {
        return ['changes' => 'array'];
    }

    public static function record(Order $order, string $event, array $before): void
    {
        $changes = [];
        $fields = $event === self::DELIVERY_UPDATED ? self::DELIVERY_FIELDS : self::FIELDS;
        foreach (array_keys($fields) as $field) {
            $previous = $before[$field] ?? null;
            $current = $event === 'deleted' ? null : $order->getRawOriginal($field);
            if ($current !== $previous) {
                $changes[$field] = ['before' => $previous, 'after' => $current];
            }
        }

        if ($changes === []) {
            return;
        }

        $actor = Auth::user();
        $order->activities()->create([
            'order_number' => $order->number,
            'actor_id' => $actor?->getAuthIdentifier(),
            'actor_name' => $actor?->name,
            'event' => $event,
            'changes' => $changes,
        ]);
    }
}
