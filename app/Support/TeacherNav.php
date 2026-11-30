<?php

namespace App\Support;

use App\Models\Notification;
use App\Models\PromotionRecord;
use App\Models\SchoolClass;
use App\Models\User;

/**
 * The two counts the Teacher menu bar shows on every Teacher screen: open alerts, and released
 * learners this Teacher could claim right now. Worked out once, by the layout's view composer.
 */
class TeacherNav
{
    /**
     * @return array{unread: int, claim: int, news: int}
     */
    public static function counts(User $user): array
    {
        $teacher = $user->teacher;

        $grades = $teacher
            ? SchoolClass::where('teacher_id', $teacher->id)
                ->where('school_year', SchoolClass::currentSchoolYear())
                ->pluck('grade_level')
                ->unique()
                ->intersect($teacher->gradesAllowed())   // a grade the teacher no longer handles cannot be claimed into
            : collect();

        return [
            // The number on the Alerts item: alerts that are open (who needs support, who is ready to
            // move up, who has gone quiet), not the routine reading summaries.
            'unread' => $teacher ? app(\App\Services\TeacherAlerts::class)->openCount($teacher) : 0,
            // Unread messages about the teacher's shared activities (shared, rated).
            'news' => app(\App\Services\RepositoryNotices::class)->unreadFor($user),
            // Same rule as the Promotions screen: a released learner is claimable only if this
            // Teacher has a current-year class for the grade they are moving up to.
            'claim' => $grades->isEmpty() ? 0 : PromotionRecord::where('status', 'Pending')->whereIn('next_grade', $grades)->count(),
        ];
    }
}
