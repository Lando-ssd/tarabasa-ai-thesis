<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * School years follow the dates a teacher types (approved by the owner on 2026-12-07), not a fixed 1 June.
 *
 * One row per teacher and school year label ("2026-2027") holds the first and last day. A class keeps only the label, so every
 * class of that year agrees. There is no data to move: a class made before this has no row, and until its teacher types the dates
 * the year is taken as 1 June to 31 May and shown as estimated (App\Support\SchoolYears), which is what the old rule did.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('school_years', function (Blueprint $table) {
            $table->id();
            $table->foreignId('teacher_id')->constrained('teachers')->cascadeOnDelete();
            $table->string('label', 9);
            $table->date('starts_on');
            $table->date('ends_on');
            $table->timestamps();
            $table->unique(['teacher_id', 'label']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('school_years');
    }
};
