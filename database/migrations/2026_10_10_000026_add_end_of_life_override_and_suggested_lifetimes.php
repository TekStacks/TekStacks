<?php

use App\Assets\Lifecycle;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * An end of life date per item that wins over the computed one, and suggested lifetimes for companies that never set
 * any.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('assets', function (Blueprint $table) {
            $table->date('end_of_life_on')->nullable()->after('purchased_at');
        });

        $suggested = Lifecycle::suggestedYears();
        foreach (DB::table('tenants')->get(['id', 'settings']) as $tenant) {
            $settings = json_decode($tenant->settings ?? '{}', true) ?: [];
            if (! empty($settings['lifecycle_years'])) {
                continue;
            }
            $settings['lifecycle_years'] = $suggested;
            DB::table('tenants')->where('id', $tenant->id)->update(['settings' => json_encode($settings)]);
        }
    }

    public function down(): void
    {
        Schema::table('assets', function (Blueprint $table) {
            $table->dropColumn('end_of_life_on');
        });
    }
};
