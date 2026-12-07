<?php

namespace App\Services;

use App\Models\Learner;
use App\Models\Notification;
use App\Models\SchoolClass;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Archive, not delete (approved by the owner on 2026-12-07, after the panel asked for no hard delete). A child and a whole account are
 * archived instead of deleted: hidden, kept and restorable. (A class is archived by TeacherClassService.) The ONE place this is decided,
 * so the website and the phone app cannot disagree.
 *
 * The rules, and why:
 *   1. A child can be archived by any guardian linked to them (anyone else gets "not found", so a code cannot be probed). The child
 *      leaves their class, cannot sign in, and drops out of every list. Readings, badges and words are kept. Any linked guardian can restore.
 *      The other guardians are told who did it. The class teacher is told without a name.
 *   2. Archiving your own account ends every sign in and hides the account. Children who have no other active guardian are archived
 *      with it (a Teacher's classes likewise; their learners are released, not deleted). Signing in again brings back only what the
 *      account archive took, not what was archived on purpose before ("archived_by").
 *   3. Nothing is erased here. Erasing for good is for the Admin, on a written request (DataErasureService, Data Privacy Act).
 */
class ArchiveService
{
    public function __construct(private readonly TeacherClassService $classes) {}

    // ---- a child ------------------------------------------------------------------------------------------------------------

    /** A guardian archives a child. */
    public function archiveChild(User $user, Learner $learner): void
    {
        $parent = $user->parentProfile;
        abort_if(! $parent || ! $parent->learners()->where('learners.id', $learner->id)->exists(), 404);

        DB::transaction(fn () => $this->hide($learner, 'guardian', $user));
    }

    /** A guardian brings an archived child back. The class is not restored: the teacher adds the child again with the Learner Code. */
    public function restoreChild(User $user, int $learnerId): Learner
    {
        $parent = $user->parentProfile;
        $learner = $parent?->archivedLearners()->where('learners.id', $learnerId)->first();
        abort_if(! $learner, 404);

        $learner->forceFill(['archived_at' => null, 'archived_by' => null])->save();

        return $learner;
    }

    // ---- an account ---------------------------------------------------------------------------------------------------------

    /**
     * What archiving this account would do, in plain sentences, for the window that asks "are you sure".
     *
     * @return array{role: string, lines: list<string>, archived: list<string>, kept: list<string>}
     */
    public function accountImpact(User $user): array
    {
        $role = (string) $user->user_type;
        $lines = [];
        $archived = [];
        $kept = [];

        if ($role === 'Parent' && ($parent = $user->parentProfile)) {
            foreach ($parent->learners()->get() as $learner) {
                $this->hasOtherActiveGuardian($learner, $parent->id) ? $kept[] = $learner->first_name : $archived[] = $learner->first_name;
            }

            if ($archived) {
                $lines[] = __(':names will be archived with it. Every reading is kept.', ['names' => $this->nameList($archived)]);
            }
            if ($kept) {
                $lines[] = __(':names stays for the other guardian.', ['names' => $this->nameList($kept)]);
            }
        }

        if ($role === 'Teacher' && ($teacher = $user->teacher)) {
            $classes = SchoolClass::where('teacher_id', $teacher->id)->get()->filter(fn (SchoolClass $c) => $c->allows('archive'));
            $learners = $classes->isEmpty() ? 0 : Learner::whereIn('class_id', $classes->pluck('id'))->count();

            if ($classes->isNotEmpty()) {
                $lines[] = ($classes->count() === 1 ? 'Your class is' : "Your {$classes->count()} classes are").' archived'.($learners > 0 ? ". The {$learners} ".($learners === 1 ? 'learner leaves' : 'learners leave').' the class. Their accounts and readings stay.' : '.');
            }
        }

        $lines[] = __('Your sign ins end and the account is hidden. Sign in again to bring it back.');
        $lines[] = __('To erase it for good, ask the administrator in writing.');

        return ['role' => $role, 'lines' => $lines, 'archived' => $archived, 'kept' => $kept];
    }

    /** A Teacher or Parent archives their own account. The caller ends the current website session. */
    public function archiveAccount(User $user): void
    {
        abort_if($user->user_type === 'Admin', 403);

        DB::transaction(function () use ($user) {
            if ($parent = $user->parentProfile) {
                foreach ($parent->learners()->get() as $learner) {
                    if (! $this->hasOtherActiveGuardian($learner, $parent->id)) {
                        $this->hide($learner, 'account', $user);
                    }
                }
            }

            if ($teacher = $user->teacher) {
                foreach (SchoolClass::where('teacher_id', $teacher->id)->get() as $class) {
                    // A class of a read-only school year is a locked record and stays as it is.
                    if ($class->allows('archive')) {
                        $this->classes->archive($user, $teacher, $class, 'account');
                    }
                }
            }

            $user->forceFill(['archived_at' => now()])->save();
        });

        $user->tokens()->delete();

        if (Schema::hasTable('sessions')) {
            DB::table('sessions')->where('user_id', $user->id)->delete();
        }
    }

    /**
     * Signing in brings an archived account back, with the children and classes that archiving it took. What was archived on purpose
     * before stays archived. Returns true when it brought something back, so the screen can say "Welcome back".
     */
    public function restoreAccount(User $user): bool
    {
        if ($user->archived_at === null) {
            return false;
        }

        DB::transaction(function () use ($user) {
            $user->forceFill(['archived_at' => null])->save();

            if ($parent = $user->parentProfile) {
                $parent->allLearners()->whereNotNull('learners.archived_at')->where('learners.archived_by', 'account')
                    ->update(['archived_at' => null, 'archived_by' => null]);
            }

            if ($teacher = $user->teacher) {
                SchoolClass::withArchived()->where('teacher_id', $teacher->id)->whereNotNull('archived_at')->where('archived_by', 'account')
                    ->update(['archived_at' => null, 'archived_by' => null]);
            }
        });

        return true;
    }

    // ------------------------------------------------------------------------------------------------------------------------

    /** Hides one child: out of the class, signed out, marked. Call inside a transaction. */
    private function hide(Learner $learner, string $by, User $actor): void
    {
        $class = $learner->schoolClass;
        $teacherUserId = $class?->teacher?->user_id;

        $learner->forceFill(['class_id' => null, 'archived_at' => now(), 'archived_by' => $by])->save();
        $learner->tokens()->delete();

        // The class teacher would otherwise just see a learner vanish. Told without a name.
        if ($teacherUserId) {
            Notification::create([
                'recipient_user_id' => $teacherUserId,
                'learner_id' => null,
                'type' => Notification::TYPE_LEARNER_REMOVED,
                'message' => "A learner in {$class->name} was archived by their family.",
            ]);
        }

        Notification::notifyForLearner(
            $learner,
            Notification::TYPE_CHILD_ARCHIVED,
            "{$actor->first_name} archived {$learner->first_name}'s profile. Restore it from Archived children.",
            includeTeacher: false,
            exceptUserId: $actor->id,
        );
    }

    /** Is another guardian, whose own account is not archived, linked to this child? */
    private function hasOtherActiveGuardian(Learner $learner, int $parentId): bool
    {
        return $learner->parents()->where('parents.id', '!=', $parentId)->whereHas('user', fn ($q) => $q->whereNull('archived_at'))->exists();
    }

    /** "Ana", "Ana and Ben", "Ana, Ben and Cai". */
    private function nameList(array $names): string
    {
        $last = array_pop($names);

        return $names ? implode(', ', $names).' '.__('and').' '.$last : (string) $last;
    }
}
