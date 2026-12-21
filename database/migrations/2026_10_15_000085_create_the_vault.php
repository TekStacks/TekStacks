<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/**
 * The Vault: secrets on the records that need them, many to many, encrypted with the company's own data key. With the
 * server's key that key is stored wrapped by VAULT_KEY; a mode a package adds may store only what browsers encrypted.
 * Seeing secrets and Add and edit secrets default to Admin, Manager and Technician.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            $table->string('vault_mode', 10)->nullable(); // tekstacks | own; locks with the first secret
            $table->text('vault_key')->nullable(); // tekstacks: the data key wrapped by VAULT_KEY
            $table->timestamp('vault_enabled_at')->nullable();
            $table->foreignId('vault_enabled_by_user_id')->nullable()->constrained('users')->nullOnDelete();
        });

        Schema::create('secrets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->string('public_id', 20)->unique();
            $table->string('kind', 12); // password | token | key_pair | certificate | note
            $table->string('label');
            $table->string('username')->nullable();
            $table->string('url', 500)->nullable();
            $table->text('public_part')->nullable();               // a public key or certificate: not secret
            $table->text('note')->nullable();
            $table->date('expires_on')->nullable();
            $table->longText('ciphertext'); // the secret parts, encrypted as one
            $table->timestamp('rotated_at')->nullable();
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['tenant_id', 'organization_id']);
        });

        Schema::create('secret_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignId('secret_id')->constrained()->cascadeOnDelete();
            $table->string('public_id', 20)->unique();
            $table->longText('ciphertext');
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('secret_links', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignId('secret_id')->constrained()->cascadeOnDelete();
            $table->morphs('linkable');
            $table->timestamp('created_at')->nullable();
            $table->unique(['secret_id', 'linkable_type', 'linkable_id']);
        });

        foreach (['secrets.view', 'secrets.manage'] as $name) {
            $permission = Permission::findOrCreate($name, 'web');
            foreach (DB::table('roles')->whereIn('name', ['Admin', 'Manager', 'Technician'])->pluck('id') as $roleId) {
                DB::table('role_has_permissions')->insertOrIgnore(['permission_id' => $permission->getKey(), 'role_id' => $roleId]);
            }
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Permission::whereIn('name', ['secrets.view', 'secrets.manage'])->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Schema::dropIfExists('secret_links');
        Schema::dropIfExists('secret_versions');
        Schema::dropIfExists('secrets');
        Schema::table('tenants', function (Blueprint $table) {
            $table->dropConstrainedForeignId('vault_enabled_by_user_id');
            $table->dropColumn(['vault_mode', 'vault_key', 'vault_enabled_at']);
        });
    }
};
