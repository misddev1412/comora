<?php

namespace App\Models;

use App\Models\Concerns\RefreshesNavigationBadges;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Order extends Model
{
    use RefreshesNavigationBadges;

    public const STATUSES = [
        'pending' => 'Chờ xác nhận', 'confirmed' => 'Đã xác nhận', 'processing' => 'Đang xử lý',
        'shipped' => 'Đang giao', 'delivered' => 'Đã giao', 'cancelled' => 'Đã hủy',
        'returned' => 'Đã trả hàng', 'refunded' => 'Đã hoàn tiền',
    ];

    private const STATUS_TRANSITIONS = [
        'pending' => ['confirmed', 'cancelled'],
        'confirmed' => ['processing', 'shipped', 'cancelled'],
        'processing' => ['shipped', 'cancelled'],
        'shipped' => ['delivered', 'returned'],
        'delivered' => ['returned'],
        'cancelled' => ['refunded'],
        'returned' => ['refunded'],
        'refunded' => [],
    ];

    public const PAYMENT_STATUSES = [
        'pending' => 'Chưa thanh toán', 'paid' => 'Đã thanh toán', 'partially_paid' => 'Thanh toán một phần',
        'failed' => 'Thất bại', 'refunded' => 'Đã hoàn tiền', 'cancelled' => 'Đã hủy',
    ];

    protected $fillable = [
        'legacy_id', 'number', 'customer_name', 'email', 'phone', 'shipping_address', 'notes',
        'shipping_carrier', 'tracking_number',
        'status', 'payment_status', 'subtotal_vnd', 'discount_vnd', 'shipping_vnd', 'tax_vnd',
        'total_vnd', 'paid_vnd', 'ordered_at', 'created_at', 'updated_at',
    ];

    /** @return list<string> */
    public function statusOptions(): array
    {
        return [$this->status, ...(self::STATUS_TRANSITIONS[$this->status] ?? [])];
    }

    protected function casts(): array
    {
        return ['ordered_at' => 'immutable_datetime', 'stock_deductions' => 'array'];
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function paymentEntries(): HasMany
    {
        return $this->hasMany(OrderPaymentEntry::class);
    }

    public function activities(): HasMany
    {
        return $this->hasMany(OrderActivity::class);
    }

    protected static function navigationBadgeColumns(): array
    {
        return ['status'];
    }
}
