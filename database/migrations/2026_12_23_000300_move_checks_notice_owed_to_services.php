<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Keeps who is still owed a failed check notice on the service, as addresses, so people reminded through a Who is
 * reminded list are owed it too, not only the service's own subscribers.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('services', function (Blueprint $table) {
            $table->json('checks_notice_owed')->nullable()->after('check_failures');
        });
        DB::table('service_subscribers')->join('users', 'users.id', '=', 'service_subscribers.user_id')
            ->where('service_subscribers.checks_notice_owed', true)->get(['service_subscribers.service_id', 'users.email'])
            ->groupBy('service_id')->each(fn ($rows, $service) => DB::table('services')->where('id', $service)
            ->update(['checks_notice_owed' => json_encode($rows->map(fn ($row) => mb_strtolower(trim((string) $row->email)))->values()->all())]));
        Schema::table('service_subscribers', fn (Blueprint $table) => $table->dropColumn('checks_notice_owed'));
    }

    public function down(): void
    {
        Schema::table('service_subscribers', function (Blueprint $table) {
            $table->boolean('checks_notice_owed')->default(false)->after('user_id');
        });
        Schema::table('services', fn (Blueprint $table) => $table->dropColumn('checks_notice_owed'));
    }
};
