<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Directory identity becomes provider-neutral core identity, so generic OIDC can reuse it and the core names no SaaS
 * module. Users get the provider beside the account's external id, issuer, email, username, how it was created and
 * its provisioning id; employees get an external id. The old names appear here only as what is renamed. Every
 * existing link is kept, and accounts holding any of it are Microsoft's, so they carry over with provider entra.
 */
return new class extends Migration
{
    /** @var array<string, string> old users column => new */
    private const USERS = [
        'entra_oid' => 'external_id', 'entra_tid' => 'identity_issuer', 'entra_email' => 'identity_email',
        'entra_upn' => 'identity_username', 'entra_source' => 'identity_source', 'scim_external_id' => 'provisioning_id',
    ];

    /**
     * @var array<string, list<array{string, string}>> table => [old index, new index] pairs, renamed with their
     *                                                 columns
     */
    private const INDEXES = [
        'users' => [['users_tenant_id_entra_oid_unique', 'users_tenant_id_external_id_unique'],
            ['users_tenant_id_scim_external_id_index', 'users_tenant_id_provisioning_id_index'],
            ['users_entra_upn_index', 'users_identity_username_index']],
        'employees' => [['employees_organization_id_entra_oid_unique', 'employees_organization_id_external_id_unique']],
    ];

    public function up(): void
    {
        $this->rename(self::USERS, ['entra_oid' => 'external_id'], fn (array $pair) => $pair);

        Schema::table('users', fn (Blueprint $table) => $table->string('identity_provider', 20)->nullable()->after('password'));
        DB::table('users')->where(function ($query) {
            foreach (self::USERS as $column) {
                $query->orWhereNotNull($column);
            }
        })->update(['identity_provider' => 'entra']);
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('identity_provider'));

        $this->rename(array_flip(self::USERS), ['external_id' => 'entra_oid'], fn (array $pair) => array_reverse($pair));
    }

    /**
     * @param  array<string, string>  $users
     * @param  array<string, string>  $others  the employees' column
     * @param  callable(array{string, string}): array{string, string}  $direction
     */
    private function rename(array $users, array $others, callable $direction): void
    {
        foreach (self::INDEXES as $name => $indexes) {
            Schema::table($name, function (Blueprint $table) use ($name, $users, $others, $indexes, $direction) {
                foreach ($name === 'users' ? $users : $others as $from => $to) {
                    $table->renameColumn($from, $to);
                }
                foreach ($indexes as $pair) {
                    $table->renameIndex(...$direction($pair));
                }
            });
        }
    }
};
