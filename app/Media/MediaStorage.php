<?php

namespace App\Media;

use App\Models\MediaFile;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use RuntimeException;
use Throwable;

class MediaStorage
{
    public const MAX_KILOBYTES = 5120;

    public const MAX_VIDEO_KILOBYTES = 51200;

    public const EXTENSIONS = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'image/avif' => 'avif',
        'image/gif' => 'gif',
    ];

    public const PRIVATE_EXTENSIONS = self::EXTENSIONS + [
        'application/pdf' => 'pdf',
        'text/plain' => 'txt',
    ];

    public const VIDEO_EXTENSIONS = [
        'video/mp4' => 'mp4',
        'video/webm' => 'webm',
    ];

    private const PUBLIC_DIRECTORIES = ['products', 'articles', 'brands', 'categories', 'storefront', 'admin'];

    public static function isVideoUrl(string $url): bool
    {
        $path = parse_url($url, PHP_URL_PATH);

        return is_string($path) && in_array(strtolower(pathinfo($path, PATHINFO_EXTENSION)), self::VIDEO_EXTENSIONS, true);
    }

    public static function enabled(): bool
    {
        $config = config('filesystems.disks.s3');

        return filled($config['key']) && filled($config['secret']) && filled($config['bucket'])
            && filter_var($config['endpoint'], FILTER_VALIDATE_URL)
            && in_array(parse_url($config['endpoint'], PHP_URL_SCHEME), ['http', 'https'], true)
            && filter_var($config['url'], FILTER_VALIDATE_URL)
            && str_starts_with($config['url'], 'https://')
            && strpbrk($config['url'], '?#') === false;
    }

    public function store(UploadedFile $file, User $owner, ?string $directory = null): MediaFile
    {
        Gate::forUser($owner)->authorize('create', MediaFile::class);

        if (! self::enabled() || ! $file->isValid()) {
            throw new InvalidArgumentException('Media storage is unavailable or the file is unsupported.');
        }

        $mime = $file->getMimeType();
        $size = $file->getSize();
        $isPublic = $directory !== null;
        $isVideo = in_array($directory, ['products', 'storefront'], true) && isset(self::VIDEO_EXTENSIONS[$mime]);
        $extensions = $isVideo ? self::VIDEO_EXTENSIONS : ($isPublic ? self::EXTENSIONS : self::PRIVATE_EXTENSIONS);
        $limit = $isVideo ? self::MAX_VIDEO_KILOBYTES : self::MAX_KILOBYTES;

        if (! isset($extensions[$mime]) || $size < 1 || $size > $limit * 1024
            || ($isPublic && ! in_array($directory, self::PUBLIC_DIRECTORIES, true))) {
            throw new InvalidArgumentException('Media storage is unavailable or the file is unsupported.');
        }

        $disk = Storage::disk('s3');
        $prefix = $isPublic ? 'images/'.$directory : 'private-media/'.$owner->id;
        $key = $prefix.'/'.Str::uuid().'.'.$extensions[$mime];
        $name = basename(str_replace('\\', '/', $file->getClientOriginalName()));
        $name = Str::substr(preg_replace('/[[:cntrl:]]/u', '', $name) ?? '', 0, 255);
        $stream = $file instanceof TemporaryUploadedFile ? $file->readStream() : fopen($file->getPathname(), 'rb');

        if (! is_resource($stream)) {
            throw new RuntimeException('Unable to read the uploaded media file.');
        }

        $client = $disk->getClient();
        $object = ['Bucket' => config('filesystems.disks.s3.bucket'), 'Key' => $key];
        try {
            // Bucket policy or the CDN grants read access. Some S3-compatible servers reject object ACLs.
            $client->putObject($object + [
                'Body' => $stream,
                'ContentLength' => $size,
                'ContentType' => $mime,
                'CacheControl' => $isPublic ? 'public, max-age=31536000, immutable' : 'private, no-store',
            ]);
        } finally {
            fclose($stream);
        }

        try {
            return $owner->mediaFiles()->create([
                'object_key' => $key,
                'original_name' => $name ?: basename($key),
                'mime_type' => $mime,
                'size' => $size,
                'is_public' => $isPublic,
            ]);
        } catch (Throwable $exception) {
            try {
                $client->deleteObject($object);
            } catch (Throwable $cleanupError) {
                report($cleanupError);
            }

            throw $exception;
        }
    }
}
