<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/**
 * A device a company adds stays its own until a site admin lets it into the library: nothing a company types reaches
 * other companies unreviewed. Submitting is library.submit (Technician and up) and approving a submission at the
 * company is library.approve (Manager and up), both of which a company's Admin can take away.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('device_models', function (Blueprint $table) {
            // listed (in the library), private (the adding company's own), pending (waiting for a Manager at the
            // company), submitted (waiting for TekStacks), rejected (turned down by either; declined_by says which).
            $table->string('library_status', 12)->default('listed')->after('possible_duplicate_of_id')->index();
            $table->foreignId('submitted_by_user_id')->nullable()->after('library_status')->constrained('users')->nullOnDelete();
            $table->timestamp('submitted_at')->nullable()->after('submitted_by_user_id');
            $table->timestamp('reviewed_at')->nullable()->after('submitted_at');
            $table->string('review_note', 500)->nullable()->after('reviewed_at');
            $table->string('declined_by', 10)->nullable()->after('review_note'); // company | tekstacks
            // turned down for abuse: never resubmitted
            $table->boolean('review_abuse')->default(false)->after('review_note');
            // When it joined the library after the first import, for the library's New devices.
            $table->timestamp('listed_at')->nullable()->after('review_abuse')->index();
        });

        // A warning a site admin files on a company, such as a library submission turned down for abuse.
        Schema::create('tenant_warnings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('about');
            $table->string('reason', 500);
            $table->string('by')->nullable();
            $table->timestamp('created_at')->nullable();
        });

        foreach (['library.submit' => ['Admin', 'Manager', 'Technician'], 'library.approve' => ['Admin', 'Manager']] as $name => $roles) {
            $permission = Permission::findOrCreate($name, 'web');
            foreach (DB::table('roles')->whereIn('name', $roles)->pluck('id') as $roleId) {
                DB::table('role_has_permissions')->insertOrIgnore(['permission_id' => $permission->getKey(), 'role_id' => $roleId]);
            }
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Permission::whereIn('name', ['library.submit', 'library.approve'])->delete();
        Schema::dropIfExists('tenant_warnings');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Schema::table('device_models', function (Blueprint $table) {
            $table->dropConstrainedForeignId('submitted_by_user_id');
            $table->dropColumn(['library_status', 'submitted_at', 'reviewed_at', 'review_note', 'declined_by', 'review_abuse', 'listed_at']);
        });
    }
};
