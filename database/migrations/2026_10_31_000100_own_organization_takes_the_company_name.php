<?php

use App\Models\Tenant;
use Illuminate\Database\Migrations\Migration;

/**
 * One name for the company and its own organization. Companies renamed before the company name carried over to the
 * own organization get it now. Clients are never touched. Each rename is saved through the model, so the audit log
 * records it; an organization that already holds the name is left alone, so running it twice writes nothing more.
 * defaultOrganization() reads across tenants by removing TenantScope by name.
 */
return new class extends Migration
{
    public function up(): void
    {
        Tenant::query()->lazyById()->each(function (Tenant $tenant) {
            $own = $tenant->defaultOrganization();
            $own->name = $tenant->name;
            $own->save();
        });
    }

    /** The names the organizations held before are not kept, so there is nothing to restore. */
    public function down(): void {}
};
