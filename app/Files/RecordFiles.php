<?php

namespace App\Files;

use App\Audit\Audit;
use App\Auth\Actor;
use App\Models\File;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Files of any kind on a record, such as the contract of a circuit. A file stays in Files whatever happens to the link.
 * Attaching a file and taking one off need files.manage and the plan's files.
 */
class RecordFiles
{
    /** @throws ValidationException when the file belongs to another client than the record, or is on the record already */
    public function attach(?Actor $actor, Model $subject, File $file): void
    {
        SaveFile::authorize($actor);
        RecordPhotos::sameClient($subject, $file);
        $added = DB::table('file_subjects')->insertOrIgnore(['tenant_id' => $subject->getAttribute('tenant_id'), 'organization_id' => $subject->getAttribute('organization_id'),
            'file_id' => $file->getKey(), 'subject_type' => $subject->getMorphClass(), 'subject_id' => $subject->getKey(), 'created_at' => now()]);
        if ($added === 0) {
            throw ValidationException::withMessages(['file' => 'That file is already attached here.']);
        }
        Audit::record('file', 'file_attached', $subject, ['file' => $file->public_id, 'name' => $file->name]);
    }

    /** Takes a file off the record; the file stays in Files. */
    public function detach(?Actor $actor, Model $subject, File $file): void
    {
        SaveFile::authorize($actor);
        $removed = DB::table('file_subjects')->where('subject_type', $subject->getMorphClass())->where('subject_id', $subject->getKey())->where('file_id', $file->getKey())->delete();
        if ($removed > 0) {
            Audit::record('file', 'file_removed', $subject, ['file' => $file->public_id, 'name' => $file->name]);
        }
    }

    /** The record's files, newest first, leaving out files whose content was deleted. @return Collection<int, File> */
    public function for(Model $subject): Collection
    {
        return File::query()->whereIn('id', DB::table('file_subjects')->where('subject_type', $subject->getMorphClass())->where('subject_id', $subject->getKey())->select('file_id'))
            ->whereNull('content_deleted_at')->latest('id')->get();
    }
}
