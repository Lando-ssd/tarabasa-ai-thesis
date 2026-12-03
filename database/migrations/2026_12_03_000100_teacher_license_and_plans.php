<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * The teacher check moves from an employee ID typed at sign up to a PRC license sent after the email is confirmed, and
 * teachers pay for a plan (the panel's revision, December 2026).
 *
 * - employee_id is no longer asked for, so it may be empty. Old rows keep what they had.
 * - license_*: the license the teacher sends and the Admin's decision. license_status is NULL until a license is sent,
 *   then 'review', 'resend' (the Admin asked for one photo again), 'approved', 'rejected', or 'legacy' for a teacher the
 *   Admin approved before licenses were asked for. The photos themselves are in license_documents.
 * - plan, plan_ends_at: the plan the teacher paid for (config/plans.php) and when it stops. plan_payments keeps each payment.
 * - welcomed_at: when the teacher saw the welcome window on the first log in, so it opens once.
 *
 * Data: every teacher already approved keeps the approval (license_status 'legacy') and gets the Plus plan until the end of
 * School Year 2026 to 2027 (April 8, 2027, DepEd Order 9, s. 2026), because they had no way to buy one.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('teachers', function (Blueprint $table) {
            $table->string('employee_id')->nullable()->change();
            $table->string('license_status', 20)->nullable();
            $table->string('license_no', 20)->nullable()->index();
            $table->date('license_valid_until')->nullable();
            $table->timestamp('license_sent_at')->nullable();
            $table->timestamp('license_decided_at')->nullable();
            $table->string('license_note', 200)->nullable();
            $table->string('plan', 20)->nullable();
            $table->timestamp('plan_ends_at')->nullable();
            $table->timestamp('welcomed_at')->nullable();
        });

        Schema::create('license_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('teacher_id')->constrained('teachers')->cascadeOnDelete();
            $table->string('kind', 10);
            $table->string('mime', 40);
            $table->unsignedInteger('bytes');
            $table->longText('data');
            $table->timestamp('created_at')->nullable();
            $table->unique(['teacher_id', 'kind']);
        });

        Schema::create('plan_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('teacher_id')->constrained('teachers')->cascadeOnDelete();
            $table->string('plan', 20);
            $table->decimal('amount', 10, 2);
            $table->string('method', 20);
            $table->string('reference', 40)->unique();
            $table->timestamp('period_start');
            $table->timestamp('period_end');
            $table->timestamp('created_at')->nullable();
        });

        DB::table('teachers')->where('status', 'Active')->update([
            'license_status' => 'legacy',
            'plan' => 'plus',
            'plan_ends_at' => '2027-04-08 15:59:59', // 11:59 PM on April 8, Philippine time (the app stores UTC)
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('plan_payments');
        Schema::dropIfExists('license_documents');
        Schema::table('teachers', function (Blueprint $table) {
            $table->dropIndex(['license_no']);
            $table->dropColumn(['license_status', 'license_no', 'license_valid_until', 'license_sent_at', 'license_decided_at', 'license_note', 'plan', 'plan_ends_at', 'welcomed_at']);
        });
    }
};
