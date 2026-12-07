<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Archive, not delete (approved by the owner on 2026-12-07, after the panel asked for no hard delete).
 *
 * A class, a child and an account are archived instead of deleted: hidden, kept, and restorable. `archived_by` says who did it:
 * the person themselves ('teacher' for a class, 'guardian' for a child) or the archiving of a whole account ('account'), so that
 * signing in again brings back only what the account archive took with it, not what was archived on purpose before.
 * Erasing for good stays with the Admin, on a written request (DataErasureService).
 *
 * Nothing is moved or rewritten: every existing row stays as it is, with no archive date.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('classes', function (Blueprint $table) {
            $table->timestamp('archived_at')->nullable();
            $table->string('archived_by', 12)->nullable();
        });

        Schema::table('learners', function (Blueprint $table) {
            $table->timestamp('archived_at')->nullable();
            $table->string('archived_by', 12)->nullable();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('archived_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('archived_at'));
        Schema::table('learners', fn (Blueprint $table) => $table->dropColumn(['archived_at', 'archived_by']));
        Schema::table('classes', fn (Blueprint $table) => $table->dropColumn(['archived_at', 'archived_by']));
    }
};
