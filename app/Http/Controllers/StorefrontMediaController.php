<?php

namespace App\Http\Controllers;

use App\Media\MediaStorage;
use App\Models\MediaFile;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Throwable;

class StorefrontMediaController extends Controller
{
    public function index(Request $request, string $type): JsonResponse
    {
        Gate::authorize('storefront.manage');
        Gate::authorize('viewAny', MediaFile::class);
        $search = Str::substr(trim($request->string('q')->toString()), 0, 120);
        $media = MediaFile::ownedBy($request->user())->where('is_public', true)
            ->whereIn('mime_type', $this->mimeTypes($type))
            ->when($search !== '', fn ($query) => $query->whereLike('original_name', '%'.addcslashes($search, '\\%_').'%'))
            ->latest('id')->simplePaginate(12);

        return response()->json([
            'files' => $media->getCollection()->map($this->fileData(...))->filter(fn (array $file) => $file['url'] !== null)->values(),
            'hasMore' => $media->hasMorePages(),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function store(Request $request, string $type, MediaStorage $storage): JsonResponse
    {
        Gate::authorize('storefront.manage');
        Gate::authorize('create', MediaFile::class);
        abort_unless(MediaStorage::enabled(), 503, 'Kho lưu trữ media chưa được cấu hình.');

        $limit = $type === 'video' ? MediaStorage::MAX_VIDEO_KILOBYTES : MediaStorage::MAX_KILOBYTES;
        $request->validate([
            'file' => ['bail', 'required', 'file', 'min:1', 'max:'.$limit, 'mimetypes:'.implode(',', $this->mimeTypes($type))],
        ], [
            'file.required' => 'Hãy chọn tệp để tải lên.',
            'file.file' => 'Không đọc được tệp đã chọn.',
            'file.min' => 'Tệp đã chọn trống.',
            'file.max' => 'Tệp vượt quá giới hạn '.($limit / 1024).' MB.',
            'file.mimetypes' => $type === 'video' ? 'Chọn video MP4 hoặc WebM.' : 'Chọn ảnh JPG, PNG, WebP, AVIF hoặc GIF.',
        ]);

        try {
            $file = $storage->store($request->file('file'), $request->user(), 'storefront');
        } catch (Throwable $exception) {
            report($exception);
            abort(502, 'Không tải được tệp lên kho media. Vui lòng thử lại.');
        }

        return response()->json($this->fileData($file), 201);
    }

    private function mimeTypes(string $type): array
    {
        return array_keys($type === 'video' ? MediaStorage::VIDEO_EXTENSIONS : MediaStorage::EXTENSIONS);
    }

    private function fileData(MediaFile $file): array
    {
        return [
            'name' => $file->original_name,
            'url' => $file->publicUrl(),
            'size' => $file->size,
        ];
    }
}
