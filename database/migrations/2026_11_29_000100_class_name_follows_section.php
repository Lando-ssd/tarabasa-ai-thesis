<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The separate "Class name" was dropped (owner's decision, 2026-11-29): a class is known by its Section. The name column stays, so
 * nothing that shows a class had to change, and now always holds the section. What each class was called before is kept in
 * former_name, so nothing is lost and this can be undone.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('classes', function (Blueprint $table) {
            $table->string('former_name')->nullable();
        });

        DB::table('classes')->update(['former_name' => DB::raw('name')]);
        DB::table('classes')->whereNotNull('section')->where('section', '!=', '')->update(['name' => DB::raw('section')]);
    }

    public function down(): void
    {
        DB::table('classes')->whereNotNull('former_name')->update(['name' => DB::raw('former_name')]);

        Schema::table('classes', function (Blueprint $table) {
            $table->dropColumn('former_name');
        });
    }
};
