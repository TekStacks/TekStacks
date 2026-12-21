<?php

namespace App\Http\Controllers;

use App\Files\FileName;
use App\Files\FileStorage;
use App\Models\File;
use App\Models\FileVersion;
use App\Tenancy\Tenancy;
use Symfony\Component\HttpFoundation\Response;

/**
 * Downloads a file's current version, or an older one, for someone who may see files in its company.
 * Behind feature:files and files.view; the organization scope keeps another client's file out of reach.
 */
class FileDownloadController
{
    public function __invoke(File $file, ?FileVersion $version = null): Response
    {
        abort_if($file->isDeleted(), 410, 'This file was deleted.');
        $version ??= $file->currentVersion;
        abort_unless($version && (int) $version->file_id === (int) $file->getKey(), 404);

        return self::send($file, $version);
    }

    /** The bytes of a version as a download: the stored blob, or a snippet's parts. */
    public static function send(File $file, FileVersion $version): Response
    {
        $headers = ['X-Content-Type-Options' => 'nosniff', 'Content-Security-Policy' => "default-src 'none'"];

        if ($version->path === null) {
            $parts = $version->parts ?? [];
            $name = count($parts) === 1 ? FileName::clean($parts[0]['name'], 'snippet.txt') : str($file->name)->slug().'.txt';
            $body = count($parts) === 1 ? $parts[0]['content'] : collect($parts)->map(fn ($p) => "# {$p['name']}\n\n{$p['content']}")->join("\n\n");

            return response()->streamDownload(fn () => print ($body), $name, ['Content-Type' => 'text/plain; charset=utf-8', ...$headers]);
        }

        $disk = app(FileStorage::class)->disk($version->storage, app(Tenancy::class)->tenant());
        abort_unless($disk->exists($version->path), 404);

        return $disk->download($version->path, FileName::clean($version->original_name ?: $file->name), ['Content-Type' => 'application/octet-stream', ...$headers]);
    }
}
