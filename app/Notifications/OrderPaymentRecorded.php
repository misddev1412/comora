<?php

namespace App\Notifications;

use App\Models\Order;

class OrderPaymentRecorded extends AdminNotification
{
    public const RECEIPT = 'receipt';

    public const REFUND = 'refund';

    /** The order was marked paid without a payment entry (edited in the order form). */
    public const PAID = 'paid';

    public function __construct(
        public int $orderId,
        public string $number,
        public string $kind,
        public ?string $amount,
        public string $paid,
        public string $total,
        public string $paymentStatus,
        public ?string $actorName,
    ) {}

    public static function fromOrder(Order $order, string $kind, ?string $amount, ?string $actorName): self
    {
        return new self($order->id, (string) $order->number, $kind, $amount, (string) $order->paid_vnd, (string) $order->total_vnd, (string) $order->payment_status, $actorName);
    }

    public static function type(): string
    {
        return 'order_payment';
    }

    public function isFullyPaid(): bool
    {
        return $this->paymentStatus === 'paid';
    }

    protected function title(): string
    {
        return match (true) {
            $this->kind === self::REFUND => 'Đã hoàn tiền cho đơn '.$this->number,
            $this->isFullyPaid() => 'Đơn '.$this->number.' đã thanh toán đủ',
            default => 'Đã ghi nhận khoản thu cho đơn '.$this->number,
        };
    }

    protected function body(): ?string
    {
        return implode(' · ', array_filter([
            $this->amount !== null ? ($this->kind === self::REFUND ? 'Hoàn ' : 'Thu ').self::money($this->amount) : null,
            'Đã thu '.self::money($this->paid).' / '.self::money($this->total),
            filled($this->actorName) ? 'Ghi nhận bởi '.$this->actorName : null,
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
        return $this->kind === self::REFUND ? 'heroicon-o-arrow-uturn-left' : 'heroicon-o-banknotes';
    }

    protected function color(): string
    {
        return $this->kind === self::REFUND ? 'warning' : 'success';
    }
}
