<?php

namespace App\Filament\Resources\QuoteRequestResource\Pages;

use App\Filament\Concerns\LinksTablePageSize;
use App\Filament\Resources\QuoteRequestResource;
use Filament\Resources\Pages\ManageRecords;

class ManageQuoteRequests extends ManageRecords
{
    use LinksTablePageSize;

    protected static string $resource = QuoteRequestResource::class;
}
