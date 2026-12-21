<?php

namespace App\Notifications;

class LowStock extends AdminNotification
{
    public function __construct(
        public int $productId,
        public string $label,
        public ?string $sku,
        public int $quantity,
        public int $threshold,
        public ?string $actorName,
    ) {}

    public static function type(): string
    {
        return 'low_stock';
    }

    protected function title(): string
    {
        return $this->quantity === 0 ? 'Hết hàng: '.$this->label : 'Tồn kho thấp: '.$this->label;
    }

    protected function body(): ?string
    {
        return implode(' · ', array_filter([
            filled($this->sku) ? 'SKU '.$this->sku : null,
            'Còn '.number_format($this->quantity, 0, ',', '.').' (mức cảnh báo '.$this->threshold.')',
            filled($this->actorName) ? 'Cập nhật bởi '.$this->actorName : null,
        ]));
    }

    protected function url(): ?string
    {
        return AdminUrl::product($this->productId);
    }

    protected function actionLabel(): string
    {
        return 'Mở sản phẩm';
    }

    protected function icon(): string
    {
        return 'heroicon-o-archive-box';
    }

    protected function color(): string
    {
        return $this->quantity === 0 ? 'danger' : 'warning';
    }
}
