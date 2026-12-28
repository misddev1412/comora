<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Brand extends Model
{
    protected $fillable = ['name', 'description', 'logo_url', 'website', 'is_partner'];

    /**
     * Brands offered in product / forklift-model pickers: non-partner brands, plus the brand the
     * record already uses so records attached to a partner brand stay valid and saveable.
     */
    public function scopeSelectableFor(Builder $query, int|string|null $currentBrandId = null): Builder
    {
        return $query->where(fn (Builder $query) => $query
            ->where('is_partner', false)
            ->when(filled($currentBrandId), fn (Builder $query) => $query->orWhereKey($currentBrandId)));
    }

    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }

    public function forkliftModels(): HasMany
    {
        return $this->hasMany(ForkliftModel::class);
    }
}
