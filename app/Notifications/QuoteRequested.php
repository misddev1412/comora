<?php

namespace App\Notifications;

use App\Models\QuoteRequest;

class QuoteRequested extends AdminNotification
{
    public function __construct(
        public int $quoteId,
        public string $reference,
        public string $customerName,
        public ?string $phone,
        public ?string $topic,
        public int $itemCount,
    ) {}

    public static function fromQuote(QuoteRequest $quote): self
    {
        return new self(
            $quote->id,
            (string) $quote->reference,
            (string) $quote->customer_name,
            $quote->phone,
            QuoteRequest::TOPICS[$quote->topic] ?? null,
            $quote->items()->count(),
        );
    }

    public static function type(): string
    {
        return 'quote_created';
    }

    protected function title(): string
    {
        return 'Yêu cầu báo giá mới từ '.$this->customerName;
    }

    protected function body(): ?string
    {
        return implode(' · ', array_filter([
            $this->reference,
            $this->topic,
            $this->itemCount > 0 ? $this->itemCount.' mặt hàng' : null,
            $this->phone,
        ]));
    }

    protected function url(): ?string
    {
        return AdminUrl::quote($this->reference, $this->quoteId);
    }

    protected function actionLabel(): string
    {
        return 'Mở yêu cầu';
    }

    protected function icon(): string
    {
        return 'heroicon-o-chat-bubble-left-right';
    }
}
