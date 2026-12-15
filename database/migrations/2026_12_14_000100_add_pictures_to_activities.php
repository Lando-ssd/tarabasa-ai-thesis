<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pictures on the reading screens (App\Support\ActivityPictures). `picture` is the word of the one picture a story or sentences
 * show; `word_pictures` says that single words show their pictures after reading. Activities written before this stay as they are.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('activities', function (Blueprint $table) {
            $table->string('picture', 30)->nullable();
            $table->boolean('word_pictures')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('activities', function (Blueprint $table) {
            $table->dropColumn(['picture', 'word_pictures']);
        });
    }
};
