<?php

namespace App\Models;

use App\Media\MediaStorage;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MediaFile extends Model
{
    protected $fillable = ['object_key', 'original_name', 'mime_type', 'size', 'is_public'];

    protected function casts(): array
    {
        return ['size' => 'integer', 'is_public' => 'boolean'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function scopeOwnedBy(Builder $query, ?User $user): Builder
    {
        return $user?->hasPermission('media.manage')
            ? $query->where('user_id', $user->id)
            : $query->whereRaw('1 = 0');
    }

    public function scopePublicLibrary(Builder $query, ?User $user, bool $includeVideos = false): Builder
    {
        $types = $includeVideos ? MediaStorage::EXTENSIONS + MediaStorage::VIDEO_EXTENSIONS : MediaStorage::EXTENSIONS;

        return $query->ownedBy($user)->where('is_public', true)->whereIn('mime_type', array_keys($types));
    }

    public function publicUrl(): ?string
    {
        $base = config('filesystems.disks.s3.url');

        return $this->is_public && filled($base) ? rtrim($base, '/').'/'.$this->object_key : null;
    }
}
