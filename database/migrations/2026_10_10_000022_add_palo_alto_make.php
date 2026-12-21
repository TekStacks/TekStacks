<?php

use App\Support\PublicId;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::table('manufacturers')->whereNull('tenant_id')->where('key', 'paloalto')->exists()) {
            return;
        }

        DB::table('manufacturers')->insert([
            'public_id' => PublicId::generate('mfr'), 'key' => 'paloalto', 'name' => 'Palo Alto Networks', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        DB::table('manufacturers')->whereNull('tenant_id')->where('key', 'paloalto')->delete();
    }
};
