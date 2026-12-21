<?php

namespace App\Models;

use App\Models\Concerns\RefreshesNavigationBadges;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class QuoteRequest extends Model
{
    use RefreshesNavigationBadges;

    public const STATUSES = ['new' => 'Mới', 'contacted' => 'Đã liên hệ', 'closed' => 'Đã đóng'];

    public const TOPICS = [
        'parts' => 'Báo giá phụ tùng',
        'sales' => 'Mua bán xe nâng',
        'service' => 'Bảo trì, sửa chữa',
        'rental' => 'Thuê xe nâng',
        'other' => 'Tư vấn khác',
        'compatibility' => 'Kiểm tra độ tương thích',
    ];

    protected $fillable = ['reference', 'customer_name', 'phone', 'email', 'address', 'topic', 'message', 'internal_notes', 'status', 'legacy_id', 'subject', 'created_at', 'updated_at'];

    public function items(): HasMany
    {
        return $this->hasMany(QuoteRequestItem::class);
    }

    public function order(): HasOne
    {
        return $this->hasOne(Order::class);
    }

    protected static function navigationBadgeColumns(): array
    {
        return ['status'];
    }
}
