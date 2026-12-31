<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Numbers each company's documentation pages A to Z, so every level of the tree starts in A to Z order. Not audited. */
return new class extends Migration
{
    public function up(): void
    {
        foreach (DB::table('doc_pages')->distinct()->pluck('tenant_id') as $tenantId) {
            foreach (DB::table('doc_pages')->where('tenant_id', $tenantId)->orderBy('title')->orderBy('id')->pluck('id') as $i => $id) {
                DB::table('doc_pages')->where('id', $id)->update(['position' => $i + 1]);
            }
        }
    }

    public function down(): void {}
};
