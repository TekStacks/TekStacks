<?php

namespace App\Files;

use App\Audit\Audit;
use App\Auth\Actor;
use App\Models\File;
use App\Models\User;
use App\Tenancy\Tenancy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Imagick;
use Throwable;

/**
 * Photos of a record, such as a rack. Photos go through Files, so the plan, storage target and quota apply as to any
 * upload; this turns a phone photo the right way up, drops its metadata (GPS location, camera, time), shrinks it and
 * links the file to the record. Adding and removing a photo need files.manage and the plan's files, as any upload does.
 */
class RecordPhotos
{
    public const MAX_SIDE = 2400;

    public const THUMB_SIDE = 480;

    private const TYPES = ['image/jpeg', 'image/png', 'image/webp', 'image/gif', 'image/heic', 'image/heif'];

    public function __construct(private readonly SaveFile $files) {}

    /**
     * $details go into the audit entry beside the file, such as where the photo came from.
     *
     * @param  array<string, string>  $details
     *
     * @throws ValidationException
     */
    public function add(?Actor $actor, Model $subject, UploadedFile $upload, ?User $by, string $name, array $details = []): File
    {
        $file = $this->store($actor, $upload, $by, $name.'.jpg');
        $this->attach($actor, $subject, $file, $details);

        return $file;
    }

    /** @throws ValidationException */
    public function store(?Actor $actor, UploadedFile $upload, ?User $by, string $name, ?string $description = null): File
    {
        SaveFile::authorize($actor);
        $unreadable = ValidationException::withMessages(['photo' => 'That photo could not be read. Use a JPEG, PNG, WebP or HEIC photo.']);
        // Imagick reads far more formats than a photo can be, PDF and SVG among them, so the bytes must be an image's first.
        if (! in_array($upload->getMimeType(), self::TYPES, true)) {
            throw $unreadable;
        }
        try {
            $image = new Imagick;
            $image->readImageBlob((string) file_get_contents($upload->getRealPath()));
            $image->autoOrient();
            if ($image->getImageWidth() > self::MAX_SIDE || $image->getImageHeight() > self::MAX_SIDE) {
                $image->thumbnailImage(self::MAX_SIDE, self::MAX_SIDE, true);
            }
            $image->stripImage();
            $image->setImageFormat('jpeg');
            $image->setImageCompressionQuality(85);
            $jpeg = $image->getImagesBlob();
            $image->thumbnailImage(self::THUMB_SIDE, self::THUMB_SIDE, true);
            $image->setImageCompressionQuality(80);
            $thumb = $image->getImagesBlob();
            $image->clear();
        } catch (Throwable) {
            throw $unreadable;
        }

        $temp = tempnam(sys_get_temp_dir(), 'pho');
        file_put_contents($temp, $jpeg);
        try {
            $file = $this->files->upload($actor, null, new UploadedFile($temp, $name, 'image/jpeg', null, true), $by, $name, $description);
        } finally {
            @unlink($temp);
        }

        // The thumbnail sits beside the photo, so every path that removes the photo's blob removes it too
        // (self::thumb).
        $version = $file->currentVersion;
        app(FileStorage::class)->disk($version->storage, app(Tenancy::class)->tenant())->put(self::thumb($version->path), $thumb);

        return $file;
    }

    /**
     * $file must be one store() kept.
     *
     * @param  array<string, string>  $details
     *
     * @throws ValidationException when the file belongs to another client than the record
     */
    public function attach(?Actor $actor, Model $subject, File $file, array $details = []): void
    {
        SaveFile::authorize($actor);
        self::sameClient($subject, $file);
        DB::table('file_subjects')->insert(['tenant_id' => $subject->getAttribute('tenant_id'), 'organization_id' => $subject->getAttribute('organization_id'),
            'file_id' => $file->getKey(), 'subject_type' => $subject->getMorphClass(), 'subject_id' => $subject->getKey(), 'created_at' => now()]);
        Audit::record('file', 'photo_added', $subject, ['file' => $file->public_id, 'name' => $file->name, ...$details]);
    }

    /**
     * Refuses a file of another client than the record it would show on.
     *
     * @throws ValidationException
     */
    public static function sameClient(Model $subject, File $file): void
    {
        if ((int) $file->organization_id !== (int) $subject->getAttribute('organization_id')) {
            throw ValidationException::withMessages(['file' => 'That file belongs to another client.']);
        }
    }

    /** Where a photo's thumbnail is kept: beside the photo, under the same name. */
    public static function thumb(string $path): string
    {
        return $path.'.thumb';
    }

    /** The record's photos, newest first, leaving out files whose content was deleted. @return Collection<int, File> */
    public function for(Model $subject): Collection
    {
        return File::query()->whereIn('id', DB::table('file_subjects')->where('subject_type', $subject->getMorphClass())->where('subject_id', $subject->getKey())->select('file_id'))
            ->whereNull('content_deleted_at')->with('currentVersion')->latest('id')->get();
    }

    /** Unlinks a photo from the record; the file stays in Files. */
    public function detach(?Actor $actor, Model $subject, File $file): void
    {
        SaveFile::authorize($actor);
        $removed = DB::table('file_subjects')->where('subject_type', $subject->getMorphClass())->where('subject_id', $subject->getKey())->where('file_id', $file->getKey())->delete();
        if ($removed > 0) {
            Audit::record('file', 'photo_removed', $subject, ['file' => $file->public_id, 'name' => $file->name]);
        }
    }
}
