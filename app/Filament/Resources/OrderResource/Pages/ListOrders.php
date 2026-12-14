<?php

namespace App\Filament\Resources\OrderResource\Pages;

use App\Filament\Resources\OrderResource;
use Filament\Resources\Pages\ManageRecords;

class ListOrders extends ManageRecords
{
    protected static string $resource = OrderResource::class;

    protected static ?string $title = 'Đơn hàng';
}
