<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * IT rooms: optional rooms at a location, rack types, usable U, numbering and depth, and rack mount depth and face on
 * equipment. All optional.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rooms', function (Blueprint $table) {
            $table->id();
            $table->string('public_id', 14)->charset('ascii')->collation('ascii_bin')->unique();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('location_id')->constrained()->restrictOnDelete();
            $table->string('name', 120);
            $table->string('floor', 40)->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::table('racks', function (Blueprint $table) {
            $table->foreignId('room_id')->nullable()->after('location_id')->constrained()->nullOnDelete();
            $table->string('type', 12)->default('four_post')->after('name'); // two_post | four_post | enclosed
            $table->unsignedTinyInteger('usable_u')->nullable()->after('height_u');
            $table->string('numbering', 6)->default('bottom')->after('usable_u'); // bottom | top
            $table->unsignedSmallInteger('depth_in')->nullable()->after('numbering');
        });

        Schema::table('assets', function (Blueprint $table) {
            $table->string('rack_depth', 4)->nullable(); // full | half
            $table->string('rack_face', 5)->nullable(); // front | rear, for half depth
        });
    }

    public function down(): void
    {
        Schema::table('assets', fn (Blueprint $table) => $table->dropColumn(['rack_depth', 'rack_face']));
        Schema::table('racks', function (Blueprint $table) {
            $table->dropConstrainedForeignId('room_id');
            $table->dropColumn(['type', 'usable_u', 'numbering', 'depth_in']);
        });
        Schema::dropIfExists('rooms');
    }
};
