<?php

namespace App\Files;

use App\Auth\Actor;
use App\Features\Feature;
use App\Models\ApiToken;
use App\Models\File;
use App\Models\FileVersion;
use App\Models\User;
use App\Support\OutboundFailure;
use App\Tenancy\Tenancy;
use App\Writes\Authorize;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Imagick;
use Throwable;

/**
 * The one way a file is written: the file and a new version together, after the storage limit is checked. Each write
 * needs files.manage and the plan's files; $by is the user the file and version are recorded against. An API token
 * records no user: its name leads the version's note instead.
 */
class SaveFile
{
    public function __construct(private readonly StorageQuota $quota, private readonly FileStorage $storage) {}

    /** A new upload, or a new version of an existing one. */
    public function upload(?Actor $actor, ?File $file, UploadedFile $upload, ?User $by, ?string $name = null, ?string $description = null, ?string $note = null): File
    {
        self::authorize($actor);
        abort_if($file?->isSnippet(), 422);
        $file ??= new File(['name' => $name ?: $upload->getClientOriginalName(), 'description' => $description]);
        $file->kind = File::UPLOAD;

        $tenant = app(Tenancy::class)->tenant();
        $target = $this->storage->target($tenant);
        $this->quota->assertUploadAllowed($tenant, $target);
        $this->quota->assertFits($tenant, (int) $upload->getSize(), onPlatform: $target === FileStorage::PLATFORM);

        $path = $this->storage->disk($target, $tenant)->putFileAs($this->folder(), $upload, Str::random(40)) ?: null;
        throw_if($path === null, ValidationException::withMessages(['file' => 'The file could not be stored. Try again.']));

        $mime = $upload->getMimeType() ?: 'application/octet-stream';
        if (in_array($mime, File::IMAGE_TYPES, true)) {
            $this->thumbnail($upload, $this->storage->disk($target, $tenant), $path, $target);
        }

        return $this->record($file, $by, ApiToken::noteFor($actor, $note), [
            'storage' => $target,
            'path' => $path,
            'original_name' => FileName::clean($upload->getClientOriginalName()),
            'mime_type' => $mime,
            'size' => (int) $upload->getSize(),
        ]);
    }

    /**
     * A small JPEG beside an uploaded image (RecordPhotos::thumb), for the Files list and the file's page. The image
     * itself is kept as it came. An image Imagick cannot read simply has no thumbnail; the full image is shown instead.
     */
    private function thumbnail(UploadedFile $upload, Filesystem $disk, string $path, string $storage): void
    {
        try {
            $image = new Imagick;
            $image->readImage($upload->getRealPath());
            $image->autoOrient();
            $image->thumbnailImage(RecordPhotos::THUMB_SIDE, RecordPhotos::THUMB_SIDE, true);
            $image->stripImage();
            $image->setImageFormat('jpeg');
            $image->setImageCompressionQuality(80);
            $blob = $image->getImagesBlob();
            $image->clear();
        } catch (Throwable) {
            // No thumbnail; FileImageController falls back to the image.
            return;
        }

        $where = ['storage' => $storage, 'path' => RecordPhotos::thumb($path)];
        try {
            if ($disk->put(RecordPhotos::thumb($path), $blob) === false) {
                Log::warning('File thumbnail could not be stored', $where + ['error' => 'The store did not confirm the write.']);
            }
        } catch (Throwable $e) {
            OutboundFailure::log('File thumbnail could not be stored', $e, $where);
        }
    }

    /** New text for an upload opened in the code editor. */
    public function text(?Actor $actor, File $file, string $content, ?User $by): File
    {
        self::authorize($actor);
        abort_unless($file->isEditableText(), 422);

        $tenant = app(Tenancy::class)->tenant();
        $target = $this->storage->target($tenant);
        $this->quota->assertUploadAllowed($tenant, $target, 'data.content');
        $this->quota->assertFits($tenant, strlen($content), 'data.content', $target === FileStorage::PLATFORM);

        $path = $this->folder().'/'.Str::random(40);
        $this->storage->disk($target, $tenant)->put($path, $content);
        $current = $file->currentVersion;

        return $this->record($file, $by, ApiToken::noteFor($actor, 'Edited'), [
            'storage' => $target, 'path' => $path, 'original_name' => $current?->original_name ?? $file->name,
            'mime_type' => $file->mime_type ?: 'text/plain', 'size' => strlen($content),
        ]);
    }

    /**
     * A new snippet, or a new version of one.
     *
     * @param  list<array{name: string, language: ?string, content: string}>  $parts
     */
    public function snippet(?Actor $actor, ?File $file, string $name, ?string $description, array $parts, ?User $by, ?string $note = null): File
    {
        self::authorize($actor);
        abort_if($file !== null && ! $file->isSnippet(), 422);
        $file ??= new File;
        $file->fill(['name' => trim($name), 'description' => $description]);
        $file->kind = File::SNIPPET;

        $parts = array_values(array_map(fn (array $p) => ['name' => trim((string) ($p['name'] ?? '')) ?: 'snippet.txt', 'language' => $p['language'] ?? null, 'content' => (string) ($p['content'] ?? '')], $parts));
        $size = array_sum(array_map(fn ($p) => strlen($p['content']), $parts));
        $this->quota->assertFits(app(Tenancy::class)->tenant(), $size, 'data.parts');

        $current = $file->currentVersion;
        if ($file->exists && $current && $current->parts === $parts) {
            $file->save();

            return $file;
        }

        return $this->record($file, $by, ApiToken::noteFor($actor, $note), ['storage' => FileStorage::PLATFORM, 'parts' => $parts, 'mime_type' => 'text/plain', 'size' => $size]);
    }

    /** Makes an old version current again, as a new version; nothing is copied or lost. */
    public function restore(?Actor $actor, File $file, FileVersion $version, ?User $by): File
    {
        self::authorize($actor);
        abort_unless((int) $version->file_id === (int) $file->getKey(), 404);

        return $this->record($file, $by, ApiToken::noteFor($actor, 'Restored from '.$version->created_at->local()->format('M j, g:i A')), $version->only(['storage', 'path', 'parts', 'original_name', 'mime_type', 'size']));
    }

    /** Takes a file out of the list, or puts it back. Nothing about its content or versions changes. */
    public function archive(?Actor $actor, File $file, bool $archived = true): File
    {
        self::authorize($actor);

        $file->forceFill(['archived_at' => $archived ? now() : null])->save();

        return $file;
    }

    public static function authorize(?Actor $actor): void
    {
        Authorize::to($actor, 'files.manage', Feature::Files);
    }

    /** @param  array<string, mixed>  $attributes */
    private function record(File $file, ?User $by, ?string $note, array $attributes): File
    {
        abort_if($file->isDeleted(), 422, 'This file was deleted.');

        return DB::transaction(function () use ($file, $by, $note, $attributes) {
            $file->created_by_user_id ??= $by?->getKey();
            $file->updated_by_user_id = $by?->getKey();
            $file->save();

            $version = new FileVersion;
            $version->forceFill([...$attributes, 'tenant_id' => $file->tenant_id, 'file_id' => $file->getKey(), 'user_id' => $by?->getKey(), 'note' => $note])->save();

            $file->forceFill(['current_version_id' => $version->getKey(), 'size' => $version->size, 'mime_type' => $version->mime_type])->save();

            return $file->setRelation('currentVersion', $version);
        });
    }

    private function folder(): string
    {
        return 'tenants/'.app(Tenancy::class)->tenant()->public_id.'/files';
    }
}
