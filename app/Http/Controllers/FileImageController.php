<?php

namespace App\Http\Controllers;

use App\Files\FileStorage;
use App\Files\RecordPhotos;
use App\Models\File;
use App\Tenancy\Tenancy;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * A file's current version shown as an image in the page (rack photos, the Files list and a file's page), or its thumbnail with ?thumb=1, for the photo formats only; anything else is
 * a download through FileDownloadController. Same permission as downloading it.
 */
class FileImageController
{
    public function __invoke(Request $request, File $file): Response
    {
        $version = $file->currentVersion ?? abort(404);
        abort_unless($version->path !== null && in_array($version->mime_type, File::IMAGE_TYPES, true) && $file->content_deleted_at === null, 404);
        $disk = app(FileStorage::class)->disk($version->storage, app(Tenancy::class)->tenant());
        $path = $request->boolean('thumb') && $disk->exists(RecordPhotos::thumb($version->path)) ? RecordPhotos::thumb($version->path) : $version->path;
        abort_unless($disk->exists($path), 404);

        return response($disk->get($path), 200, [
            'Content-Type' => $version->mime_type,
            'Cache-Control' => 'private, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'",
        ]);
    }
}
