<?php

namespace App\Models\Concerns;

use App\Filament\Resources\Support\NavigationBadgeCounts;

/** Clears the cached admin navigation badge counts when a counted record changes. */
trait RefreshesNavigationBadges
{
    /** @return list<string> Columns that move a badge count when they change. */
    abstract protected static function navigationBadgeColumns(): array;

    protected static function bootRefreshesNavigationBadges(): void
    {
        static::created(static fn () => NavigationBadgeCounts::forget());
        static::deleted(static fn () => NavigationBadgeCounts::forget());
        static::updated(static function (self $model): void {
            if ($model->wasChanged(static::navigationBadgeColumns())) {
                NavigationBadgeCounts::forget();
            }
        });
    }
}
