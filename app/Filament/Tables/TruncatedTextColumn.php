<?php

namespace App\Filament\Tables;

use Filament\Tables\Columns\TextColumn;

class TruncatedTextColumn extends TextColumn
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->extraAttributes(['class' => 'admin-truncated-cell'])
            ->tooltip(fn (?string $state): ?string => $state);
    }
}
