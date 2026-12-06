<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * The first reading check is now the only place a child's reading level comes from (the panel's revision, December 2026).
 *
 * - reading_checks: one row per finished check, with every number the teacher and the parent are shown: the letters and
 *   words parts, and for each story read the words, the miscues by kind, the word reading score, the questions by kind,
 *   the comprehension score, the Phil-IRI level of that story (Table 7 and Table 8 of the Phil-IRI Manual 2018) and the
 *   reading speed. Kept as JSON because a check reads one, two or three stories.
 * - learners.reading_band and reading_band_rung: the level the check gave (non, frustration, instructional, independent)
 *   and the ladder rung the child was placed on at that moment (App\Support\ReadingLevel::band reads them).
 *
 * Data: the Parent no longer describes the child's reading when adding them. A level that came only from the Parent's
 * answers (a child with no finished check) is cleared, so the child shows "Not checked yet" until the check is done, and
 * the Parent's old answers are deleted because nothing uses them any more. Levels from a check stay as they are.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reading_checks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('learner_id')->constrained('learners')->cascadeOnDelete();
            $table->string('grade_level', 20);
            $table->unsignedTinyInteger('letters_correct')->nullable();
            $table->unsignedTinyInteger('letters_total')->nullable();
            $table->unsignedTinyInteger('words_correct')->nullable();
            $table->unsignedTinyInteger('words_total')->nullable();
            $table->json('parts');
            $table->json('stories');
            $table->string('band', 20);
            $table->unsignedTinyInteger('start_rung');
            $table->string('channel', 10)->default('web');
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
            $table->index(['learner_id', 'finished_at']);
        });

        Schema::table('learners', function (Blueprint $table) {
            $table->string('reading_band', 20)->nullable();
            $table->unsignedTinyInteger('reading_band_rung')->nullable();
        });

        DB::table('learners')
            ->whereNull('reading_rung')
            ->whereNotIn('id', DB::table('reading_sessions')->select('learner_id')->where('session_type', 'Diagnostic'))
            ->update(['mastery_level' => null]);

        DB::table('learners')->update(['reading_stage' => null, 'placement_answers' => null]);
    }

    public function down(): void
    {
        Schema::table('learners', function (Blueprint $table) {
            $table->dropColumn(['reading_band', 'reading_band_rung']);
        });

        Schema::dropIfExists('reading_checks');
    }
};
