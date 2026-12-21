<?php

namespace App\Tenancy;

use App\Audit\Audit;
use App\Billing\OwnedDataRegistry;
use App\Events\CompanyDeleting;
use App\Models\Tenant;
use App\Models\User;
use App\Support\PurgeRows;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/**
 * @api
 */
final class CompanyDeleter
{
    /** @param  array<string, mixed>  $details  added to the audit entry */
    public function delete(Tenant $tenant, ?string $reason = null, array $details = []): void
    {
        $id = $tenant->getKey();
        $label = "{$tenant->name} ({$tenant->slug})";
        $publicId = $tenant->public_id;

        $owned = app(OwnedDataRegistry::class)->all();
        // Packages act on what is about to go, and may hand back what to do once it has.
        $after = [];
        foreach ($owned as $entry) {
            $after[] = $entry->accountDeleting ? ($entry->accountDeleting)($tenant) : null;
        }

        $userIds = User::withoutGlobalScope(TenantScope::class)->where('tenant_id', $id)->pluck('id');

        DB::transaction(function () use ($tenant, $id, $userIds, $details) {
            Schema::disableForeignKeyConstraints();

            // Checks are per connection and survive a rollback, so a failure must not leave them off.
            try {
                DB::table('sessions')->whereIn('user_id', $userIds)->delete();
                DB::table('sign_in_codes')->where('owner_type', (new User)->getMorphClass())->whereIn('owner_id', $userIds)->delete();
                CompanyDeleting::dispatch($tenant, $details);

                // Every table with a tenant_id, the audit log included: the account is gone.
                app(PurgeRows::class)->purge('tenant_id', $id, skip: ['tenants']);

                DB::table('tenants')->where('id', $id)->delete();
            } finally {
                Schema::enableForeignKeyConstraints();
            }
        });

        foreach (array_filter($after) as $then) {
            $then();
        }

        // Files on the platform's disk, the core's and each package's; anything in the company's own bucket is theirs
        // to keep.
        Storage::disk('attachments')->deleteDirectory('tenants/'.$publicId);
        foreach ($owned as $entry) {
            if ($entry->files) {
                ($entry->files)($tenant);
            }
        }

        Audit::record('billing', 'account_deleted', null, array_filter(['account' => $label, 'tenant' => $publicId, 'reason' => $reason], fn ($value) => $value !== null) + $details);
    }
}
