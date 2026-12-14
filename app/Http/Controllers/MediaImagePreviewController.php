<?php

namespace App\Http\Controllers;

use App\Media\MediaStorage;
use App\Models\MediaFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MediaImagePreviewController extends Controller
{
    public function __invoke(MediaFile $mediaFile): StreamedResponse
    {
        Gate::authorize('view', $mediaFile);
        abort_unless(isset(MediaStorage::EXTENSIONS[$mediaFile->mime_type]), 404);

        $stream = Storage::disk('s3')->readStream($mediaFile->object_key);
        abort_unless(is_resource($stream), 404);

        return response()->stream(function () use ($stream): void {
            try {
                fpassthru($stream);
            } finally {
                fclose($stream);
            }
        }, 200, [
            'Content-Type' => $mediaFile->mime_type,
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
