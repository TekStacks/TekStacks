<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** A new record or the changed fields of one, proposed by a source and waiting to be applied or rejected. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('incoming_updates', function (Blueprint $table) {
            $table->id();
            $table->string('public_id', 14)->charset('ascii')->collation('ascii_bin')->unique();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('import_batch_id')->constrained()->cascadeOnDelete();
            $table->string('source', 60);
            $table->string('record_type', 60);
            $table->unsignedBigInteger('record_id')->nullable();
            $table->string('kind', 10); // new | changed
            $table->json('values');
            $table->unsignedInteger('row')->nullable();
            $table->string('state', 10)->default('pending'); // pending | applied | rejected
            $table->text('reason')->nullable();
            $table->foreignId('resolved_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();
            $table->index(['tenant_id', 'state', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('incoming_updates');
    }
};
