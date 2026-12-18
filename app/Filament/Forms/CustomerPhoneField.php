<?php

namespace App\Filament\Forms;

use Closure;
use Filament\Forms\Components\TextInput;
use Illuminate\Database\Eloquent\Model;

class CustomerPhoneField
{
    public static function make(int $maxLength): TextInput
    {
        return TextInput::make('phone')->label('Điện thoại')->type('tel')->maxLength($maxLength)
            ->rule(fn (?Model $record): Closure => function (string $attribute, mixed $value, Closure $fail) use ($record): void {
                if ($value === $record?->phone) {
                    return;
                }

                if (! is_string($value) || ! preg_match('/^\+?(?=(?:[^0-9]*[0-9]){9,15}[^0-9]*$)[0-9 .()-]+$/D', $value)) {
                    $fail('Nhập số điện thoại hợp lệ gồm 9 đến 15 chữ số.');
                }
            });
    }
}
