<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A parent chooses the language and text size of their own screens (config/parent_ui.php).
     *
     * The "language spoken at home" question about a child is gone, and the answers given before are cleared (approved by the
     * owner on 2026-12-07). The empty column stays, because an old migration is never edited.
     */
    public function up(): void
    {
        Schema::table('parents', function (Blueprint $table) {
            $table->string('ui_language', 3)->default('en');
            $table->string('ui_text_size', 8)->default('normal');
        });

        DB::table('learners')->whereNotNull('home_language')->update(['home_language' => null]);
    }

    public function down(): void
    {
        Schema::table('parents', function (Blueprint $table) {
            $table->dropColumn(['ui_language', 'ui_text_size']);
        });
    }
};
