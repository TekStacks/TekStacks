<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One row per holding period of an asset. Snapshots are copies, not references, so later edits to the asset or the
 * employee never rewrite the past.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('asset_custody', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('asset_id')->constrained()->restrictOnDelete();
            $table->foreignId('employee_id')->nullable()->constrained('employees')->restrictOnDelete();
            $table->foreignId('status_id')->nullable()->constrained('asset_statuses')->nullOnDelete();
            $table->string('status', 20);
            $table->json('employee_snapshot')->nullable();
            $table->json('location_snapshot')->nullable();
            $table->json('asset_snapshot_start');
            $table->json('asset_snapshot_end')->nullable();
            $table->json('accessories')->nullable(); // handed out with it: Charger, Dock
            $table->json('accessories_missing')->nullable(); // not returned at check in
            $table->timestamp('started_at');
            $table->timestamp('ended_at')->nullable();
            $table->foreignId('started_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('ended_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('start_note')->nullable();
            $table->text('end_note')->nullable();
            $table->timestamps();

            $table->index(['asset_id', 'ended_at']);
            $table->index(['employee_id', 'ended_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('asset_custody');
    }
};
