<?php

namespace App\Filament\Concerns;

use Livewire\Attributes\Url;

trait LinksTablePageSize
{
    #[Url(as: 'perPage', keep: true)]
    public $tableRecordsPerPage;
}
