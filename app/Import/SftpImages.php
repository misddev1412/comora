<?php

namespace App\Import;

use App\Media\ImageCompleteness;
use App\Media\MediaStorage;
use App\Models\MediaFile;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use Filament\Facades\Filament;
use finfo;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Normalizer;
use RecursiveCallbackFilterIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use Throwable;

/**
 * Attaches pictures dropped over SFTP to products. The file name is the SKU: "LOC-01.jpg" is the cover,
 * "LOC-01_2.jpg" an extra picture.
 */
class SftpImages
{
    public const INBOX = 'cho-xu-ly';

    public const FAILED = 'loi';

    public const DONE = 'da-xong';

    public const KEEP_DAYS = 30;

    private const MAX_FILES = 500;

    /** How long a picture that looks cut off may wait for the rest of its upload. */
    private const STALLED_SECONDS = 600;

    public function __construct(private readonly MediaStorage $storage) {}

    /** @return array{done: int, failed: int, waiting: int} */
    public function import(string $account, string $email): array
    {
        $result = ['done' => 0, 'failed' => 0, 'waiting' => 0];
        $home = config('sftp.root').'/'.$account;
        // The SFTP container creates the folders. A missing one means it has not started yet.
        foreach ([self::INBOX, self::FAILED, self::DONE] as $folder) {
            if (is_link("{$home}/{$folder}") || ! is_dir("{$home}/{$folder}")) {
                return $result;
            }
        }

        $this->prune($home);
        $files = $this->settledFiles($home, $account, $result);
        if ($files === []) {
            return $result;
        }

        $owner = User::query()->where('email', $email)->first();
        $allowed = $owner !== null && $owner->canAccessPanel(Filament::getPanel('admin'))
            && Gate::forUser($owner)->allows('update', Product::class)
            && Gate::forUser($owner)->allows('create', MediaFile::class);

        foreach ($files as $path => $since) {
            $name = $this->fileName($path);
            try {
                $problem = $allowed ? $this->attach($path, $name, $since, $owner) : 'Tài khoản quản trị gắn với tài khoản SFTP này không còn quyền tải ảnh hoặc sửa sản phẩm.';
            } catch (Throwable $exception) {
                // Storage or database trouble: keep this file and the rest for the next run.
                report($exception);
                $result['waiting'] += count($files) - $result['done'] - $result['failed'];

                break;
            }

            if ($problem === null) {
                $result['waiting']++;

                continue;
            }
            $this->move($path, $home.'/'.($problem === '' ? self::DONE : self::FAILED), $name, $problem);
            $result[$problem === '' ? 'done' : 'failed']++;
        }

        // A file dropped again under the same name has to settle anew.
        $seen = array_filter(Cache::get($this->cacheKey($account), []), is_file(...), ARRAY_FILTER_USE_KEY);
        Cache::put($this->cacheKey($account), $seen, now()->addDay());

        return $result;
    }

    /**
     * Files whose size and time did not change since the previous run, main pictures first.
     *
     * @param  array{done: int, failed: int, waiting: int}  $result
     * @return array<string, int> Path => when it was first seen in this state.
     */
    private function settledFiles(string $home, string $account, array &$result): array
    {
        $key = $this->cacheKey($account);
        $before = Cache::get($key, []);
        $seen = $settled = $unsettled = [];

        // Hidden files are what macOS leaves beside every copied picture. Links could point outside the folder.
        $visible = new RecursiveCallbackFilterIterator(
            new RecursiveDirectoryIterator("{$home}/".self::INBOX, RecursiveDirectoryIterator::SKIP_DOTS),
            fn (SplFileInfo $file): bool => ! $file->isLink() && ! str_starts_with($file->getFilename(), '.'),
        );
        foreach (new RecursiveIteratorIterator($visible, RecursiveIteratorIterator::LEAVES_ONLY, RecursiveIteratorIterator::CATCH_GET_CHILD) as $file) {
            if (! $file->isFile()) {
                continue;
            }
            $path = $file->getPathname();
            clearstatcache(true, $path);
            $stat = @stat($path);
            if ($stat === false) {
                continue; // Renamed or deleted meanwhile.
            }
            $state = $stat['size'].'-'.$stat['mtime'];
            $same = ($before[$path]['state'] ?? null) === $state;
            $seen[$path] = ['state' => $state, 'since' => $same ? $before[$path]['since'] : now()->getTimestamp()];
            $same ? $settled[$path] = $seen[$path]['since'] : $unsettled[$this->group($path)] = true;
        }
        Cache::put($key, $seen, now()->addDay());

        // Pictures of one product wait for each other, so that they are added in order.
        $ready = array_filter($settled, fn (string $path): bool => ! isset($unsettled[$this->group($path)]), ARRAY_FILTER_USE_KEY);
        uksort($ready, fn (string $a, string $b): int => strnatcasecmp(pathinfo($a, PATHINFO_FILENAME), pathinfo($b, PATHINFO_FILENAME)));
        $ready = array_slice($ready, 0, self::MAX_FILES, true);
        $result['waiting'] += count($seen) - count($ready);

        return $ready;
    }

    /** @return string|null Empty when attached, null when the file should wait, otherwise the problem to report. */
    private function attach(string $path, string $name, int $since, User $owner): ?string
    {
        $size = filesize($path);
        if ($size > MediaStorage::MAX_KILOBYTES * 1024) {
            return 'Ảnh lớn hơn 5 MB.';
        }
        // One copy in memory: what gets checked is what gets uploaded, even if the file changes now.
        $contents = file_get_contents($path, length: MediaStorage::MAX_KILOBYTES * 1024 + 1);
        if ($contents === false || strlen($contents) !== $size) {
            return null;
        }
        $mime = (new finfo(FILEINFO_MIME_TYPE))->buffer($contents);
        if ($size === 0 || (isset(MediaStorage::EXTENSIONS[$mime]) && ! ImageCompleteness::check($contents, $mime))) {
            return now()->getTimestamp() - $since < self::STALLED_SECONDS ? null : 'Ảnh bị hỏng hoặc tải lên chưa hết. Hãy tải lại.';
        }
        if (! isset(MediaStorage::EXTENSIONS[$mime])) {
            return 'File phải là ảnh JPG, PNG, WebP, GIF hoặc AVIF.';
        }

        [$product, $isMain, $problem] = $this->product(pathinfo($name, PATHINFO_FILENAME));
        if ($product === null) {
            return $problem;
        }
        if ($this->alreadyAttached($product, $name, $size, $owner)) {
            return 'Ảnh này đã có trong sản phẩm.';
        }

        $file = $this->upload($contents, $name, $owner);
        try {
            $attached = DB::transaction(function () use ($product, $isMain, $file): bool {
                $product = Product::query()->whereKey($product->id)->lockForUpdate()->first();
                if ($product === null) {
                    return false;
                }
                if ($isMain && blank($product->image_path)) {
                    $product->image_path = $file->publicUrl();
                    if ($product->use_default_cover) {
                        $product->use_default_cover = false;
                    }
                } else {
                    $product->gallery = [...($product->gallery ?? []), $file->publicUrl()];
                }
                $product->save();

                return true;
            });
        } catch (Throwable $exception) {
            $this->discard($file);

            throw $exception;
        }
        if (! $attached) {
            $this->discard($file);

            return 'Sản phẩm vừa bị xóa.';
        }

        return '';
    }

    /** @return array{Product|null, bool, string} Product, whether the picture is its main one, and the problem. */
    private function product(string $stem): array
    {
        // The whole name first: an SKU may itself end in "_2".
        $candidates = [[$stem, true]];
        if (preg_match('/^(.+)_\d+$/u', $stem, $match)) {
            $candidates[] = [$match[1], false];
        }

        foreach ($candidates as [$sku, $isMain]) {
            $products = Product::query()->whereRaw('lower(sku) = lower(?)', [$sku])->limit(3)->get();
            $product = $products->count() === 1 ? $products->first() : $products->firstWhere('sku', $sku);
            if ($product !== null) {
                return [$product, $isMain, ''];
            }
            if ($products->isNotEmpty()) {
                return [null, $isMain, "Có nhiều sản phẩm có SKU “{$sku}”, chỉ khác chữ hoa và chữ thường. Hãy đặt tên file đúng chữ hoa, chữ thường."];
            }
        }
        foreach ($candidates as [$sku]) {
            if (ProductVariant::query()->whereRaw('lower(sku) = lower(?)', [$sku])->exists()) {
                return [null, true, "“{$sku}” là SKU của biến thể. Hãy dùng SKU của sản phẩm."];
            }
        }

        return [null, true, "Không có sản phẩm nào có SKU “{$candidates[count($candidates) - 1][0]}”."];
    }

    private function alreadyAttached(Product $product, string $name, int $size, User $owner): bool
    {
        $urls = [$product->image_path, ...($product->gallery ?? [])];

        return $owner->mediaFiles()->where('original_name', $name)->where('size', $size)->get()
            ->contains(fn (MediaFile $file): bool => in_array($file->publicUrl(), $urls, true));
    }

    private function upload(string $contents, string $name, User $owner): MediaFile
    {
        $path = tempnam(sys_get_temp_dir(), 'sftp-image');

        try {
            file_put_contents($path, $contents);

            // "test" only skips the check that PHP itself received the file in this request.
            return $this->storage->store(new UploadedFile($path, $name, test: true), $owner, 'products');
        } finally {
            unlink($path);
        }
    }

    private function discard(MediaFile $file): void
    {
        try {
            Storage::disk('s3')->delete($file->object_key);
            $file->delete();
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    private function move(string $path, string $folder, string $name, string $problem): void
    {
        $target = $folder.'/'.$name;
        if (file_exists($target) || is_link($target)) {
            $target = $folder.'/'.pathinfo($name, PATHINFO_FILENAME).'.'.now()->format('Ymd-His').'-'.Str::lower(Str::random(4)).'.'.pathinfo($name, PATHINFO_EXTENSION);
        }
        if (! @rename($path, $target)) {
            report("Unable to move the SFTP picture {$path}.");

            return;
        }
        touch($target); // The retention period starts now, not when the picture was taken.
        if ($problem !== '') {
            file_put_contents($target.'.txt', "\u{FEFF}{$problem}\r\n");
        }
    }

    private function prune(string $home): void
    {
        foreach ([self::FAILED, self::DONE] as $folder) {
            foreach (new \FilesystemIterator("{$home}/{$folder}") as $file) {
                if ($file->isFile() && ! $file->isLink() && $file->getMTime() < now()->subDays(self::KEEP_DAYS)->getTimestamp()) {
                    @unlink($file->getPathname());
                }
            }
        }
    }

    private function cacheKey(string $account): string
    {
        return 'sftp-images:'.$account;
    }

    private function group(string $path): string
    {
        return Str::lower(preg_replace('/_\d+$/', '', pathinfo($this->fileName($path), PATHINFO_FILENAME)));
    }

    /** macOS sends accented names in decomposed form. */
    private function fileName(string $path): string
    {
        return Normalizer::normalize(basename($path)) ?: basename($path);
    }
}
