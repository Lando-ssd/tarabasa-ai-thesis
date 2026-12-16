<?php

namespace App\Services;

use App\Models\AdminAction;
use App\Models\DataErasure;
use App\Models\Learner;
use App\Models\Notification;
use App\Models\ParentAccount;
use App\Models\SchoolClass;
use App\Models\Teacher;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Erasing a child's profile or a whole account FOR GOOD. Since 2026-12-07 this is done only by the Admin, on a written request from the
 * person (the Data Privacy Act right to erasure, and what an app store asks of an app that lets people create accounts). Everyone else
 * archives instead (ArchiveService, TeacherClassService::archive): hidden, kept and restorable. The ONE place erasing is decided.
 *
 * What the rules are, and why:
 *   1. The Admin can erase a Teacher or Parent account, with a reason that is kept in the activity log. The log keeps no name. An
 *      Admin account is never erased here.
 *   2. A Parent's account takes with it the children who have no other guardian, archived or not. A Teacher's account takes the
 *      classes (archived ones too), the assignments and the shared library listings; the learners stay (their parents own them) and
 *      are simply left without a class.
 *   3. A Teacher who released learners for promotion that nobody has claimed yet cannot be erased until those are claimed, otherwise
 *      those children would be stuck between grades with no record to claim.
 *   4. What is erased is erased: rows, phone sign ins, website sessions and the child's photo file. What stays is activity content a
 *      Teacher wrote (children's reading history points at it) but with the Teacher's name and class details taken off it.
 *   5. A line is kept that an erasure happened (DataErasure), with nothing that could identify the person.
 */
class DataErasureService
{
    /** What an Admin picks when erasing an account. An erasure is only done on a written request ("Other" needs a note). */
    public const ADMIN_REASONS = [
        'A written request from the person',
        'A written request from their school',
        'It was made by mistake',
        'Other',
    ];

    /** @var list<string> files to delete from disk once the database change has gone through */
    private array $photos = [];

    /** Why this account cannot be erased yet, in a sentence for the Admin, or null when it can. */
    public function blockedReason(User $user): ?string
    {
        if (! ($teacher = $user->teacher)) {
            return null;
        }

        $pending = DB::table('promotion_records')->where('released_by_teacher_id', $teacher->id)->where('status', 'Pending')->count();

        return $pending === 0 ? null : "This teacher released {$pending} ".($pending === 1 ? 'learner' : 'learners').' for promotion that no teacher has claimed yet. They would be stuck between grades. Another teacher has to claim them first (Promotions).';
    }

    /** Removes one account made by the test data tool, the same way as any erasure. Refuses every other account. */
    public function eraseTestAccount(User $target): void
    {
        $pattern = '/^'.preg_quote((string) config('test_data.email_prefix'), '/').'[^@]+@'.preg_quote((string) config('test_data.email_domain'), '/').'$/';
        abort_unless($target->user_type !== 'Admin' && preg_match($pattern, (string) $target->email) === 1, 403);

        $role = (string) $target->user_type;
        $children = $this->erasing(fn () => $this->eraseAccount($target));
        DataErasure::note('account', $role, 'admin', $children);
    }

    /**
     * The Admin erases a Teacher or Parent account for good, on a written request. Never an Admin.
     *
     * @throws ValidationException under `account` when it cannot be done yet
     */
    public function deleteByAdmin(User $admin, User $target, string $reason, ?string $note): string
    {
        abort_if($target->user_type === 'Admin', 403);

        if ($blocked = $this->blockedReason($target)) {
            throw ValidationException::withMessages(['account' => $blocked]);
        }

        $role = (string) $target->user_type;
        $children = $this->erasing(fn () => $this->eraseAccount($target));
        DataErasure::note('account', $role, 'admin', $children);
        AdminAction::recordErasure($admin, $role, $reason, $note);

        return "The {$role} account was erased".($children > 0 ? ' with '.$children.($children === 1 ? ' child' : ' children') : '').'.';
    }

    // ------------------------------------------------------------------------------------------------------------------------

    /** Runs a deletion in one transaction, then removes the files it freed (a missing file must never undo a deletion). */
    private function erasing(callable $work): mixed
    {
        $this->photos = [];

        try {
            $result = DB::transaction($work);
        } catch (\Throwable $e) {
            Log::error('A deletion failed and was rolled back', ['error' => $e->getMessage()]);

            throw ValidationException::withMessages(['account' => 'Something went wrong and nothing was erased. Please try again in a moment.']);
        }

        foreach ($this->photos as $path) {
            try {
                Storage::disk('public')->delete($path);
            } catch (\Throwable) {
                // The record is gone; a leftover file is not worth failing the request for.
            }
        }

        return $result;
    }

    /** Every row about one child, then the child. Written out table by table so it does not depend on the database enforcing cascades. */
    private function eraseLearner(Learner $learner): void
    {
        $id = $learner->id;

        $learner->tokens()->delete();

        // A recording still waiting to be scored is deleted with the child, not left in the temporary folder.
        \App\Models\ScoringJob::where('learner_id', $id)->get()->each->discardAudio();

        foreach (['scoring_jobs', 'notifications', 'personal_word_bank', 'learner_badges', 'game_plays', 'repository_unlocks', 'payments', 'repository_ratings', 'teacher_alert_actions', 'learner_pin_changes', 'promotion_records', 'activity_assignments', 'reading_sessions', 'parent_learners', 'consent_records', 'learner_photos'] as $table) {
            DB::table($table)->where('learner_id', $id)->delete();
        }

        if ($learner->avatar_photo_path) {
            $this->photos[] = $learner->avatar_photo_path;
        }

        // The class teacher would otherwise just see a learner vanish. Told without a name: the point of deleting is that the name goes.
        $class = $learner->schoolClass;
        $teacherUserId = $class?->teacher?->user_id;

        DB::table('learners')->where('id', $id)->delete();

        if ($teacherUserId) {
            Notification::create([
                'recipient_user_id' => $teacherUserId,
                'learner_id' => null,
                'type' => Notification::TYPE_LEARNER_REMOVED,
                'message' => "A learner in {$class->name} was removed. The profile was erased on request.",
            ]);
        }
    }

    /** @return int how many children were deleted along with the account */
    private function eraseAccount(User $user): int
    {
        $children = 0;

        if ($parent = $user->parentProfile) {
            $children = $this->eraseParentSide($parent);
        }

        if ($teacher = $user->teacher) {
            $this->eraseTeacherSide($teacher);
        }

        $id = $user->id;
        $role = (string) $user->user_type;

        // The activity log keeps that something was done, not who it was done to.
        DB::table('admin_actions')->where('target_user_id', $id)->update(['target_name' => "a deleted {$role} account", 'detail' => null]);
        DB::table('notifications')->where('recipient_user_id', $id)->delete();
        DB::table('learner_pin_changes')->where('user_id', $id)->update(['user_id' => null]);
        DB::table('consent_records')->where('user_id', $id)->delete();
        DB::table('user_photos')->where('user_id', $id)->delete(); // the person's own profile photo (the foreign key would also remove it)
        DB::table('password_reset_tokens')->where('email', $user->email)->delete();
        $user->tokens()->delete();

        if (Schema::hasTable('sessions')) {
            DB::table('sessions')->where('user_id', $id)->delete();
        }

        $user->delete();

        return $children;
    }

    private function eraseParentSide(ParentAccount $parent): int
    {
        $erased = 0;

        foreach ($parent->allLearners()->get() as $learner) {
            $others = $learner->parents()->where('parents.id', '!=', $parent->id)->pluck('parents.id');

            if ($others->isEmpty()) {
                $this->eraseLearner($learner);
                $erased++;

                continue;
            }

            $this->leave($parent->user, $parent, $learner, $others->first());
        }

        // What is left that is theirs: ratings they gave, unlocks for children who were deleted, and the links.
        DB::table('repository_ratings')->where('parent_id', $parent->id)->delete();
        DB::table('repository_unlocks')->where('parent_id', $parent->id)->delete();
        DB::table('payments')->where('parent_id', $parent->id)->delete();
        DB::table('parent_learners')->where('parent_id', $parent->id)->delete();
        $parent->delete();

        return $erased;
    }

    private function eraseTeacherSide(Teacher $teacher): void
    {
        $id = $teacher->id;
        $classIds = SchoolClass::withArchived()->where('teacher_id', $id)->pluck('id');

        // The learners stay with their parents; they just no longer have a class.
        if ($classIds->isNotEmpty()) {
            DB::table('learners')->whereIn('class_id', $classIds)->update(['class_id' => null]);
        }

        // The teacher's own pictures on their activities go with them.
        DB::table('activity_photos')->whereIn('activity_id', DB::table('activities')->where('created_by_teacher_id', $id)->select('id'))->delete();

        // The activities stay (reading history points at them) but lose the person and the class details written into them.
        DB::table('activities')->where('created_by_teacher_id', $id)->update(['created_by_teacher_id' => null, 'teacher_notes' => null, 'generation_basis' => null, 'photo_version' => null]);

        $listingIds = DB::table('open_repository_listings')->where('teacher_id', $id)->pluck('id');
        if ($listingIds->isNotEmpty()) {
            DB::table('repository_ratings')->whereIn('listing_id', $listingIds)->delete();
            DB::table('repository_unlocks')->whereIn('listing_id', $listingIds)->delete();
            DB::table('payments')->whereIn('listing_id', $listingIds)->delete();
            DB::table('open_repository_listings')->whereIn('id', $listingIds)->delete();
        }

        DB::table('activity_assignments')->where('assigned_by_teacher_id', $id)->delete();
        DB::table('activity_generations')->where('teacher_id', $id)->delete();
        DB::table('teacher_alert_actions')->where('teacher_id', $id)->delete();
        DB::table('promotion_records')->where('released_by_teacher_id', $id)->delete();
        DB::table('promotion_records')->where('claimed_by_teacher_id', $id)->update(['claimed_by_teacher_id' => null]);

        if ($classIds->isNotEmpty()) {
            DB::table('promotion_records')->whereIn('released_from_class_id', $classIds)->update(['released_from_class_id' => null]);
            DB::table('promotion_records')->whereIn('claimed_into_class_id', $classIds)->update(['claimed_into_class_id' => null]);
            DB::table('activity_assignments')->whereIn('class_id', $classIds)->delete();
            DB::table('classes')->whereIn('id', $classIds)->delete();
        }

        DB::table('school_years')->where('teacher_id', $id)->delete();

        // The teacher's own practice words and sentences, and which starter items they hid, go with them (the starter set stays).
        DB::table('practice_item_hides')->where('teacher_id', $id)->delete();
        DB::table('practice_items')->where('teacher_id', $id)->delete();

        $teacher->delete();
    }

    /**
     * One guardian steps away from a child who stays. An unlock paid for the child is not lost with the parent who happened to press the
     * button, this parent keeps no alerts about the child, and the guardians who stay are told who left (first name and relationship only).
     */
    private function leave(User $user, ParentAccount $parent, Learner $learner, int $keeperParentId): void
    {
        $relationship = $parent->allLearners()->where('learners.id', $learner->id)->first()?->pivot?->relationship;

        DB::table('repository_unlocks')->where('learner_id', $learner->id)->where('parent_id', $parent->id)->update(['parent_id' => $keeperParentId]);
        DB::table('payments')->where('learner_id', $learner->id)->where('parent_id', $parent->id)->update(['parent_id' => $keeperParentId]);
        DB::table('notifications')->where('recipient_user_id', $user->id)->where('learner_id', $learner->id)->delete();
        DB::table('consent_records')->where('user_id', $user->id)->where('learner_id', $learner->id)->delete();
        $parent->allLearners()->detach($learner->id);

        $who = $user->first_name.($relationship ? " ({$relationship})" : '');
        Notification::notifyForLearner($learner, Notification::TYPE_GUARDIAN_REMOVED, "{$who} is no longer a guardian of {$learner->first_name}.", includeTeacher: false);
    }
}
