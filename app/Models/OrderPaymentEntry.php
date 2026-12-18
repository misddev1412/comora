<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['actor_id', 'actor_name', 'type', 'amount_vnd', 'method', 'reference'])]
class OrderPaymentEntry extends Model
{
    public const UPDATED_AT = null;

    public const TYPES = [
        'opening' => 'Số dư trước đối soát',
        'receipt' => 'Thu tiền',
        'refund' => 'Hoàn tiền',
    ];

    public const METHODS = [
        'cash' => 'Tiền mặt',
        'bank_transfer' => 'Chuyển khoản',
        'card' => 'Thẻ',
        'cod' => 'Thu hộ (COD)',
        'other' => 'Khác',
    ];

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
