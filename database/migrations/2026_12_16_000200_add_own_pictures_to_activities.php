<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A teacher's own photo or drawing on a story (App\Services\ActivityPhotos). Kept in the database, like profile photos, because
 * the free host's disk is wiped when the website restarts. Its own table, so the `activities` rows every page loads do not carry
 * the picture around; `activities.photo_version` is the cheap "this activity has one" marker (null = none) that changes whenever
 * the picture does, so its address changes too.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('activity_photos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('activity_id')->unique()->constrained('activities')->cascadeOnDelete();
            $table->string('mime', 20);
            $table->longText('data');
            $table->timestamp('updated_at')->nullable();
        });

        Schema::table('activities', function (Blueprint $table) {
            $table->unsignedBigInteger('photo_version')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('activities', function (Blueprint $table) {
            $table->dropColumn('photo_version');
        });

        Schema::dropIfExists('activity_photos');
    }
};
