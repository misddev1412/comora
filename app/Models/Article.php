<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class Article extends Model
{
    protected $fillable = [
        'legacy_id', 'title', 'title_color', 'slug', 'summary', 'body', 'image_path', 'seo_title',
        'seo_description', 'published_at', 'created_at', 'updated_at',
    ];

    protected function casts(): array
    {
        return ['published_at' => 'immutable_datetime'];
    }

    public function publicationStatus(): string
    {
        return match (true) {
            $this->published_at === null => 'Bản nháp',
            $this->published_at->isFuture() => 'Đã lên lịch',
            default => 'Đã xuất bản',
        };
    }

    public function scopePublished(Builder $query): Builder
    {
        return $query->where('published_at', '<=', now());
    }
}
