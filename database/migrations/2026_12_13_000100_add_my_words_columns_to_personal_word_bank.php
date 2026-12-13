<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('personal_word_bank', function (Blueprint $table) {
            // The day of the last dot earned in "My words" (Asia/Manila), so a word earns at most one dot a day there.
            $table->date('practised_on')->nullable();
            // A teacher or parent took the word off the child's list. The row is kept so a later miss does not bring it back.
            $table->timestamp('removed_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('personal_word_bank', function (Blueprint $table) {
            $table->dropColumn(['practised_on', 'removed_at']);
        });
    }
};
