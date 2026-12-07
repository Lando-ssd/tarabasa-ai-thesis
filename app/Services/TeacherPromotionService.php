<?php

namespace App\Services;

use App\Models\Learner;
use App\Models\PromotionRecord;
use App\Models\SchoolClass;
use App\Models\Teacher;
use Illuminate\Support\Facades\DB;

/**
 * Grade Promotions (Teacher Actor Prompt Step 9): a teacher releases a learner for the next grade, and any teacher with a matching class
 * claims them. The website's PromotionController and the phone app's Api\TeacherMoreApiController both call this.
 */
class TeacherPromotionService
{
    /**
     * Release: clears the learner's class and creates a Pending record. The learner stays fully Active, just unassigned until claimed by
     * any teacher (possibly a different one, possibly the same one next year) with a matching class. Grade 3 has no next grade.
     */
    public function release(Teacher $teacher, Learner $learner): PromotionRecord
    {
        $class = $learner->schoolClass;

        abort_unless($class && $class->teacher_id === $teacher->id, 403, 'That learner is not in one of your classes.');
        // Learners are released to the next grade when the year is winding down (its last days, or just after it ended), not before.
        $class->ensureAllows('release');

        $gradeNumber = (int) substr($learner->grade_level, 6);
        abort_if($gradeNumber >= 3, 403, 'Grade 3 has no next grade — this Learner cannot be released for promotion.');

        $record = PromotionRecord::create([
            'learner_id' => $learner->id,
            'released_by_teacher_id' => $teacher->id,
            'next_grade' => 'Grade '.($gradeNumber + 1),
            'status' => 'Pending',
            'released_from_class_id' => $class->id,
        ]);

        $learner->update(['class_id' => null]);

        return $record;
    }

    /**
     * Claim: the class AND the learner's grade are both set from the claimed class (the grade is never typed). The class is re-verified on
     * the server (ownership, grade match, a school year that can still take learners). Two teachers pressing Claim at the same moment: only one can win; the
     * record is locked and read again inside the lock.
     *
     * @return array{record: PromotionRecord, class: SchoolClass}
     */
    public function claim(Teacher $teacher, PromotionRecord $record, int $classId): array
    {
        abort_if($record->status !== 'Pending', 403, 'This promotion has already been claimed.');
        abort_if($record->learner?->isArchived(), 403, 'This profile is archived.');

        $class = SchoolClass::where('teacher_id', $teacher->id)
            ->where('id', $classId)
            ->allowing($teacher->id, 'receive')
            ->first();

        abort_unless($class && $class->grade_level === $record->next_grade, 403, 'That class is not a valid claim target.');

        // A class holds one grade, and a teacher only takes learners into a grade they handle: a Grade 1 teacher with an old Grade 2 class
        // (from when they handled both) cannot claim into it. The refusal says so and where to change it.
        abort_unless(in_array($class->grade_level, $teacher->gradesAllowed(), true), 403, "You do not handle {$class->grade_level}, so {$class->name} cannot take new learners. Change the grades you handle in Profile if that is wrong.");

        $claimed = DB::transaction(function () use ($record, $teacher, $class) {
            $locked = PromotionRecord::whereKey($record->id)->lockForUpdate()->first();
            if ($locked === null || $locked->status !== 'Pending') {
                return false;
            }

            $locked->update([
                'claimed_by_teacher_id' => $teacher->id,
                'status' => 'Claimed',
                'claimed_at' => now(),
                'claimed_into_class_id' => $class->id,
            ]);

            $locked->learner->update([
                'class_id' => $class->id,
                'grade_level' => $class->grade_level,
            ]);

            return true;
        });

        abort_unless($claimed, 403, 'This promotion has already been claimed.');

        return ['record' => $record->refresh(), 'class' => $class];
    }
}
