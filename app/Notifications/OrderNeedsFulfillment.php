<?php

namespace App\Notifications;

use App\Models\Order;

class OrderNeedsFulfillment extends AdminNotification
{
    /** Order statuses that hand an order to the warehouse. */
    public const STATUSES = ['confirmed', 'processing'];

    public function __construct(
        public int $orderId,
        public string $number,
        public string $customerName,
        public string $status,
        public ?string $actorName,
    ) {}

    public static function fromOrder(Order $order, string $status, ?string $actorName): self
    {
        return new self($order->id, (string) $order->number, (string) $order->customer_name, $status, $actorName);
    }

    public static function type(): string
    {
        return 'order_fulfillment';
    }

    protected function title(): string
    {
        return 'Đơn '.$this->number.' cần xuất kho';
    }

    protected function body(): ?string
    {
        return implode(' · ', array_filter([
            $this->customerName,
            'Trạng thái: '.(Order::STATUSES[$this->status] ?? $this->status),
            filled($this->actorName) ? 'Cập nhật bởi '.$this->actorName : null,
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
        return 'heroicon-o-truck';
    }

    protected function color(): string
    {
        return 'warning';
    }
}
