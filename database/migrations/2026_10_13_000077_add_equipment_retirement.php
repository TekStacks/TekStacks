<?php

use App\Support\PublicId;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The Equipment retirement checklist: a step can do something when ticked, the wipe step records who wiped the drive,
 * and every company gets the template unless it already has one by that name. Nothing a company wrote is changed.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('checklist_items', function (Blueprint $table) {
            $table->string('does', 20)->nullable()->after('asset_id');
        });

        Schema::table('assets', function (Blueprint $table) {
            $table->foreignId('data_sanitized_by_user_id')->nullable()->after('data_sanitization_method')->constrained('users')->nullOnDelete();
        });

        // Written out here, not read from ChecklistTemplate::DEFAULTS, so a later change to the defaults never reaches
        // back into this migration.
        $template = [
            'name' => 'Equipment retirement',
            'description' => 'Taking replaced or broken equipment out of service: data, management, licenses, the drive wipe and disposal.',
            'applies_to' => 'asset',
            'collect_equipment' => false,
            'steps' => [
                ['title' => 'Confirm the replacement is in service and the person has what they need', 'details' => null, 'does' => null],
                ['title' => 'Copy off anything that must be kept', 'details' => 'Local files, browser bookmarks, anything not already in OneDrive or on a share.', 'does' => null],
                ['title' => 'Remove it from device management, the RMM and the directory', 'details' => 'Intune or Autopilot, the RMM agent, and its computer object in Entra or Active Directory.', 'does' => null],
                ['title' => 'Free its license seats and remove it from backup and monitoring', 'details' => null, 'does' => null],
                ['title' => 'Wipe the drive', 'details' => 'Records when, how and who on the equipment.', 'does' => 'wipe'],
                ['title' => 'Take off the asset label, or mark it to be reused', 'details' => null, 'does' => null],
                ['title' => 'Sell, donate, recycle or scrap it', 'details' => 'Ticked when the equipment is disposed.', 'does' => 'dispose'],
            ],
        ];

        $now = now();
        foreach (DB::table('tenants')->pluck('id') as $tenantId) {
            if (DB::table('checklist_templates')->where('tenant_id', $tenantId)->where('name', $template['name'])->exists()) {
                continue;
            }
            DB::table('checklist_templates')->insert([...$template, 'steps' => json_encode($template['steps']),
                'sort' => (int) DB::table('checklist_templates')->where('tenant_id', $tenantId)->max('sort') + 1,
                'public_id' => PublicId::generate('clt'), 'tenant_id' => $tenantId, 'created_at' => $now, 'updated_at' => $now]);
        }
    }

    public function down(): void
    {
        Schema::table('assets', function (Blueprint $table) {
            $table->dropConstrainedForeignId('data_sanitized_by_user_id');
        });
        Schema::table('checklist_items', function (Blueprint $table) {
            $table->dropColumn('does');
        });
    }
};
