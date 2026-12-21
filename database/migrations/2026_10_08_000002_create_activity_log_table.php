<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The audit log: spatie/laravel-activitylog's table plus who, where and in which tenant. Append only. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('activity_log', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->nullable()->index(); // null for platform events
            $table->foreignId('organization_id')->nullable()->index();
            $table->string('log_name')->nullable()->index();
            $table->string('event')->nullable();
            $table->text('description');
            $table->nullableMorphs('subject', 'subject');
            $table->string('actor_type', 20); // user | admin | system | sync | api
            $table->nullableMorphs('causer', 'causer');
            $table->foreignId('impersonator_id')->nullable();
            $table->json('properties')->nullable();
            $table->uuid('batch_uuid')->nullable()->index();
            $table->string('ip', 45)->nullable();
            $table->string('user_agent', 512)->nullable();
            $table->uuid('request_id')->nullable()->index();
            $table->timestamps();

            $table->index(['tenant_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('activity_log');
    }
};
