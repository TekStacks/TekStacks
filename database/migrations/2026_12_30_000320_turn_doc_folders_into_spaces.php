<?php

use App\Docs\FoldersToSpaces;
use App\Models\Tenant;
use App\Tenancy\Tenancy;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Turns each company's documentation folders into spaces and parent pages. The folders stay. */
return new class extends Migration
{
    public function up(): void
    {
        Tenant::query()->lazyById()->each(fn (Tenant $tenant) => app(Tenancy::class)->run($tenant, fn () => app(FoldersToSpaces::class)(
            DB::table('doc_folders')->where('tenant_id', $tenant->getKey())->orderBy('name')->orderBy('id')->get(),
            DB::table('doc_pages')->where('tenant_id', $tenant->getKey())->whereNotNull('folder_id')->pluck('folder_id', 'id')->all(),
        )));
    }

    /** The pages stay as they are. */
    public function down(): void {}
};
