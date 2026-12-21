<?php

namespace App\Files;

use App\Features\CompanyLimits;
use App\Features\Feature;
use App\Models\DocAttachment;
use App\Models\FileVersion;
use App\Models\Tenant;
use App\Tenancy\OrganizationScope;
use App\Tenancy\TenantScope;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * How much of the platform's storage a company uses, and whether one more upload fits its plan. Everything stored on
 * the platform counts: documentation attachments, files, snippets and old versions. A company's own storage never does.
 */
class StorageQuota
{
    public function usedBytes(Tenant $tenant): int
    {
        $attachments = (int) DocAttachment::withoutGlobalScope(TenantScope::class)->withoutGlobalScope(OrganizationScope::class)->where('tenant_id', $tenant->getKey())->sum('size');

        return $attachments + $this->fileBytes($tenant);
    }

    /** Bytes held by files and their versions on the platform disk. */
    protected function fileBytes(Tenant $tenant): int
    {
        $versions = FileVersion::withoutGlobalScope(TenantScope::class)->where('tenant_id', $tenant->getKey())->where('storage', FileStorage::PLATFORM);

        // A restored version points at the blob it restored, so each stored blob counts once.
        $blobs = (int) (clone $versions)->whereNotNull('path')->select('path', DB::raw('max(size) as size'))->groupBy('path')->get()->sum('size');
        $snippets = (int) (clone $versions)->whereNull('path')->whereNotNull('parts')->sum('size');

        return $blobs + $snippets;
    }

    /** Null means unlimited. */
    public function limitBytes(Tenant $tenant): ?int
    {
        return app(CompanyLimits::class)->storageBytes($tenant);
    }

    /** The largest single upload in kilobytes, for upload fields. Null means unlimited. */
    public function largestFileKb(Tenant $tenant): ?int
    {
        return app(CompanyLimits::class)->largestFileKb($tenant);
    }

    /**
     * Refuses an upload of $bytes that would pass the plan's largest file or storage, with a way forward. Going to the
     * company's own storage, neither limit applies.
     */
    public function assertFits(Tenant $tenant, int $bytes, string $field = 'file', bool $onPlatform = true): void
    {
        if (! $onPlatform) {
            return;
        }

        $largestKb = $this->largestFileKb($tenant);
        if ($largestKb !== null && $bytes > $largestKb * 1024) {
            throw ValidationException::withMessages([$field => 'Your plan takes files up to '.($largestKb / 1024).' MB.']);
        }

        $this->assertRoomFor($tenant, $bytes, $field);
    }

    /**
     * Refuses $bytes more that would pass the plan's storage, whatever the size of each file: a document upload checks
     * the total of the images it is about to store, each of which is checked against the largest file on its own.
     */
    public function assertRoomFor(Tenant $tenant, int $bytes, string $field = 'file'): void
    {
        $limit = $this->limitBytes($tenant);
        if ($limit !== null && $this->usedBytes($tenant) + $bytes > $limit) {
            throw ValidationException::withMessages([$field => 'Your plan includes '.($limit / 1024 ** 3).' GB of storage, and this would pass it. Remove old files or versions, choose a larger plan on the Billing page'.($tenant->hasFeature(Feature::OwnStorage) ? ', or connect your own storage.' : '.')]);
        }
    }

    /**
     * Refuses an uploaded file bound for TekStacks storage on a plan without PlatformFiles (MSP): those files go to the
     * company's own storage. Snippets and documentation attachments are not uploads and are not checked here.
     */
    public function assertUploadAllowed(Tenant $tenant, string $target, string $field = 'file'): void
    {
        if ($target === FileStorage::PLATFORM && ! $tenant->hasFeature(Feature::PlatformFiles)) {
            throw ValidationException::withMessages([$field => 'Uploaded files go to your own storage on your plan. Connect it under Administration, Storage, then upload again.']);
        }
    }

    public static function human(int $bytes): string
    {
        foreach (['GB' => 1024 ** 3, 'MB' => 1024 ** 2, 'KB' => 1024] as $unit => $size) {
            if ($bytes >= $size) {
                return round($bytes / $size, 1).' '.$unit;
            }
        }

        return $bytes.' bytes';
    }
}
