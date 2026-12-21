<?php

namespace App\Notifications;

use App\Models\Order;

class OrderCreated extends AdminNotification
{
    public function __construct(
        public int $orderId,
        public string $number,
        public string $customerName,
        public string $total,
        public ?string $actorName,
        public bool $fromQuote = false,
    ) {}

    public static function fromOrder(Order $order, ?string $actorName, bool $fromQuote): self
    {
        return new self($order->id, (string) $order->number, (string) $order->customer_name, (string) $order->total_vnd, $actorName, $fromQuote);
    }

    public static function type(): string
    {
        return 'order_created';
    }

    protected function title(): string
    {
        return 'Đơn hàng mới '.$this->number;
    }

    protected function body(): ?string
    {
        return implode(' · ', array_filter([
            $this->customerName,
            self::money($this->total),
            $this->fromQuote ? 'Chuyển từ báo giá' : null,
            filled($this->actorName) ? 'Tạo bởi '.$this->actorName : null,
        ]));
    }

    protected function url(): ?string
    {
        return AdminUrl::order($this->number, $this->orderId);
    }

    protected function actionLabel(): string
    {
        return 'Mở đơn hàng';
    }

    protected function icon(): string
    {
        return 'heroicon-o-shopping-bag';
    }
}
