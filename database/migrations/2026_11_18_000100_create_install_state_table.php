<?php

use App\Install\InstallRecord;
use App\Install\RecordInstallState;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The install wide state that exists before any company does: when the install was sealed (finished
 * installing) and the version of TekStacks that last migrated it. One row at most, read with no company set; a fresh install has none, so it reads as not sealed.
 *
 * An install that already has a company (tekstacks.com, a dev database, a Community install from before the
 * installer) finished installing long ago, so it is sealed here at the running version and nothing changes for it.
 * The table is created only when missing, so the data step can run again on its own.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('install_state')) {
            Schema::create('install_state', function (Blueprint $table) {
                $table->id();
                $table->timestamp('sealed_at')->nullable();
                $table->string('version', 20)->nullable();
                $table->timestamps();
            });
        }

        // Every company, soft deleted or not: the query builder applies no tenant scope. The seal is read directly, not
        // through InstallState, whose fail safe answer would hide a failed read here.
        if (DB::table('tenants')->exists() && InstallRecord::query()->whereNotNull('sealed_at')->doesntExist()) {
            app(RecordInstallState::class)->seal();
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('install_state');
    }
};
