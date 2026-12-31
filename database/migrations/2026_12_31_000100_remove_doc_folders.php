<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Removes documentation folders, which are spaces and parent pages by now, and each page's note of the folder it was in.
 * Removes nothing while a company has folders that were not turned into spaces.
 */
return new class extends Migration
{
    /** @throws RuntimeException naming each company that has folders that were not turned into spaces */
    public function up(): void
    {
        $this->refuseUnconverted();

        Schema::table('doc_pages', function (Blueprint $table) {
            $table->dropConstrainedForeignId('folder_id');
        });
        Schema::drop('doc_folders');
    }

    /** The table and the column come back empty: the folders themselves are gone. */
    public function down(): void
    {
        Schema::create('doc_folders', function (Blueprint $table) {
            $table->id();
            $table->string('public_id', 14)->charset('ascii')->collation('ascii_bin')->unique();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('parent_id')->nullable()->constrained('doc_folders')->restrictOnDelete();
            $table->string('name');
            $table->timestamps();

            $table->index(['organization_id', 'parent_id']);
        });
        Schema::table('doc_pages', function (Blueprint $table) {
            $table->foreignId('folder_id')->nullable()->after('parent_id')->constrained('doc_folders')->restrictOnDelete();
        });
    }

    private function refuseUnconverted(): void
    {
        $pages = DB::table('doc_pages')->join('tenants', 'tenants.id', '=', 'doc_pages.tenant_id')
            ->whereNotNull('doc_pages.folder_id')->whereNull('doc_pages.space_id')
            ->groupBy('tenants.id', 'tenants.name')->orderBy('tenants.name')->selectRaw('tenants.id, tenants.name, COUNT(*) as pages')->get();
        $folders = DB::table('tenants')->whereIn('id', DB::table('doc_folders')->select('tenant_id'))
            ->whereNotIn('id', DB::table('doc_spaces')->select('tenant_id'))->whereNotIn('id', $pages->pluck('id'))->orderBy('name')->pluck('name');

        $companies = [
            ...$pages->map(fn (object $company) => "{$company->name} ({$company->pages} ".($company->pages == 1 ? 'page' : 'pages').' still in a folder)'),
            ...$folders->map(fn (string $name) => "{$name} (no folder turned into a space)"),
        ];
        if ($companies !== []) {
            throw new RuntimeException('Documentation folders were not removed, because some were not turned into spaces: '.implode(', ', $companies)
                .'. Nothing was deleted. Restore the backup taken before the update, then run the update again.');
        }
    }
};
