<?php

namespace App\Orders;

use Illuminate\Validation\ValidationException;

class OrderPayment
{
    public const AMOUNT_PATTERN = '/^[0-9]{1,13}(?:\.[0-9]{1,2})?$/D';

    public const COLLECTION_STATES = ['pending', 'partially_paid', 'paid'];

    public const FIELDS = ['payment_status', 'paid_vnd', 'total_vnd'];

    public static function changed(array $before, array $after): bool
    {
        return $before['payment_status'] !== $after['payment_status']
            || self::amount($before['paid_vnd']) !== self::amount($after['paid_vnd'])
            || self::amount($before['total_vnd']) !== self::amount($after['total_vnd']);
    }

    public static function validate(array $data): void
    {
        $expected = self::statusForAmounts($data['paid_vnd'] ?? 0, $data['total_vnd'] ?? 0);
        $actual = $data['payment_status'] ?? 'pending';

        if (in_array($actual, self::COLLECTION_STATES, true) && $actual !== $expected) {
            throw ValidationException::withMessages([
                'payment_status' => 'Chọn trạng thái thanh toán phù hợp với số tiền đã thu và tổng tiền đơn.',
            ]);
        }
    }

    public static function statusForAmounts(mixed $paidVnd, mixed $totalVnd): string
    {
        $total = self::amount($totalVnd);
        if ($total === null) {
            throw ValidationException::withMessages(['total_vnd' => 'Tổng tiền phải không âm và có tối đa hai chữ số thập phân.']);
        }

        $paid = self::amount($paidVnd);
        if ($paid === null || $paid > $total) {
            throw ValidationException::withMessages(['paid_vnd' => 'Số tiền đã thu phải hợp lệ và không được vượt quá tổng tiền đơn.']);
        }

        return match (true) {
            $paid === 0 => 'pending',
            $paid === $total => 'paid',
            default => 'partially_paid',
        };
    }

    public static function decimal(int $hundredths): string
    {
        return sprintf('%d.%02d', intdiv($hundredths, 100), $hundredths % 100);
    }

    /** Convert VND to hundredths for exact comparisons with historical fractional amounts. */
    public static function amount(mixed $value): ?int
    {
        if (! is_scalar($value) || ! preg_match(self::AMOUNT_PATTERN, (string) $value)) {
            return null;
        }

        [$whole, $fraction] = array_pad(explode('.', (string) $value, 2), 2, '');

        return (int) $whole * 100 + (int) str_pad($fraction, 2, '0');
    }
}
