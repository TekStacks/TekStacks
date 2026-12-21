<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What goes in a rack that is not equipment, such as a shelf, a blanking panel or a cable manager, and equipment that
 * sits on a shelf instead of taking U itself.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rack_items', function (Blueprint $table) {
            $table->id();
            $table->string('public_id', 14)->charset('ascii')->collation('ascii_bin')->unique();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('rack_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 20); // shelf | blank | cable_manager | other
            $table->string('label', 120)->nullable();
            $table->unsignedTinyInteger('rack_u');
            $table->unsignedTinyInteger('rack_units')->default(1);
            $table->string('rack_depth', 4)->nullable(); // full | half
            $table->string('rack_face', 5)->default('front'); // front | rear
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::table('assets', function (Blueprint $table) {
            $table->foreignId('shelf_id')->nullable()->after('rack_face')->constrained('rack_items')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('assets', function (Blueprint $table) {
            $table->dropConstrainedForeignId('shelf_id');
        });
        Schema::dropIfExists('rack_items');
    }
};
