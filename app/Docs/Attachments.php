<?php

namespace App\Docs;

use App\Auth\Actor;
use App\Files\FileName;
use App\Files\StorageQuota;
use App\Models\ApiToken;
use App\Models\DocAttachment;
use App\Models\DocPage;
use App\Models\User;
use App\Tenancy\Tenancy;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * A file or image uploaded into a documentation page: an image or PDF, no larger than DocAttachment::MAX_KB, and inside
 * the plan's largest file and storage. Needs docs.manage and the plan's documentation.
 */
final class Attachments
{
    public function __construct(private readonly StorageQuota $quota) {}

    /**
     * Keeps an upload on the private disk, under its company, in the page's client or the current one. $by is the user
     * or API token it is recorded against, or null for the system.
     */
    public function store(?Actor $actor, ?DocPage $page, UploadedFile $file, ?Actor $by, string $field = 'file'): DocAttachment
    {
        SavePage::authorize($actor, $page);

        $tenant = app(Tenancy::class)->tenant();
        if (! in_array($file->getMimeType(), DocAttachment::TYPES, true)) {
            throw ValidationException::withMessages([$field => 'Attach an image (PNG, JPEG, GIF or WebP) or a PDF.']);
        }
        if ((int) $file->getSize() > DocAttachment::MAX_KB * 1024) {
            throw ValidationException::withMessages([$field => 'Attachments are up to '.(DocAttachment::MAX_KB / 1024).' MB.']);
        }
        $this->quota->assertFits($tenant, (int) $file->getSize(), $field);

        $path = $file->store('tenants/'.$tenant->public_id, 'attachments');
        $attachment = new DocAttachment;
        try {
            $attachment->forceFill([
                'organization_id' => $page?->organization_id ?? app(Tenancy::class)->organization()->getKey(),
                'original_name' => FileName::clean($file->getClientOriginalName()),
                'mime_type' => $file->getMimeType(),
                'size' => $file->getSize(),
                'uploaded_by_user_id' => $by instanceof User ? $by->getKey() : null,
                'uploaded_by_api_token_id' => $by instanceof ApiToken ? $by->getKey() : null,
                'path' => $path,
            ])->save();
        } catch (Throwable $e) {
            // A file with no row is an orphan nothing else can find to delete.
            Storage::disk('attachments')->delete($path);

            throw $e;
        }

        return $attachment;
    }
}
