<?php

namespace App\Files;

use App\Audit\Audit;
use App\Auth\Actor;
use App\Models\File;
use App\Models\FileShare;
use App\Models\User;
use App\Support\OutboundFailure;
use App\Tenancy\Tenancy;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Deletes a file's content and keeps its record: every version's stored bytes or snippet text is removed, live links
 * are turned off, and the file stays listed under Deleted with its versions, who made it and its activity. The activity
 * entry carries the details itself. Needs files.manage and the plan's files.
 */
class DeleteFile
{
    public function __construct(private readonly FileStorage $storage) {}

    public function __invoke(?Actor $actor, File $file, ?User $by): void
    {
        SaveFile::authorize($actor);
        abort_if($file->content_deleted_at !== null, 422);
        $tenant = app(Tenancy::class)->tenant();
        $versions = $file->versions()->get();

        $sharesOff = DB::transaction(function () use ($file, $by, $versions) {
            $live = $file->shares()->get()->filter(fn (FileShare $s) => $s->isLive());
            $live->each(fn (FileShare $s) => $s->forceFill(['revoked_at' => now()])->save());

            foreach ($versions as $version) {
                $version->forceFill(['parts' => null])->save();
            }

            $file->forceFill(['content_deleted_at' => now(), 'content_deleted_by_user_id' => $by?->getKey(), 'archived_at' => $file->archived_at ?? now()])->save();

            return $live->count();
        });

        // The bytes go after the record says so; a blob that will not delete is reported, not hidden.
        $leftBehind = 0;
        foreach ($versions->whereNotNull('path')->groupBy('storage') as $storage => $group) {
            foreach ($group->pluck('path')->unique() as $path) {
                $where = ['file' => $file->public_id, 'storage' => $storage, 'path' => $path];
                try {
                    if ($this->storage->disk($storage, $tenant)->delete([$path, RecordPhotos::thumb($path)]) === false) {
                        Log::warning('Stored file could not be removed', $where + ['error' => 'The store did not confirm the delete.']);
                        $leftBehind++;
                    }
                } catch (Throwable $e) {
                    OutboundFailure::log('Stored file could not be removed', $e, $where);
                    $leftBehind++;
                }
            }
        }

        Audit::record('file', 'deleted', $file, array_filter([
            'file' => $file->name,
            'kind' => $file->isSnippet() ? 'snippet' : 'upload',
            'size' => StorageQuota::human($file->size),
            'versions' => $versions->count(),
            'share links turned off' => $sharesOff ?: null,
            'files that could not be removed from storage' => $leftBehind ?: null,
        ]));
    }
}
