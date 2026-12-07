<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Notification extends Model
{
    public $timestamps = false;

    public const TYPE_SESSION_SUMMARY = 'Session Summary';

    public const TYPE_NEEDS_ATTENTION = 'Needs Attention';

    public const TYPE_LEVEL_CONFIRMED = 'Level Confirmed';

    /** A parent tells every guardian when someone new is linked to their child, and when a teacher adds the child to a class. */
    public const TYPE_GUARDIAN_LINKED = 'Guardian Linked';

    public const TYPE_CLASS_JOINED = 'Class Joined';

    /** The other way round: a teacher took the child out of a class, or closed the class (told to the child's guardians). */
    public const TYPE_CLASS_LEFT = 'Class Left';

    /** A guardian set a new PIN for the child (told to the OTHER guardians), and a child was locked out after five wrong PINs (told to every guardian). */
    public const TYPE_PIN_CHANGED = 'PIN Changed';

    public const TYPE_PIN_LOCKED = 'PIN Locked';

    /** A guardian left a child (told to the guardians who stay), and a child's profile was deleted by the parent (told to the class teacher, without a name). */
    public const TYPE_GUARDIAN_REMOVED = 'Guardian Removed';

    public const TYPE_LEARNER_REMOVED = 'Learner Removed';

    /** A guardian archived a child (told to the other guardians, who can restore the profile). */
    public const TYPE_CHILD_ARCHIVED = 'Child Archived';

    /** The Admin's answer to a teacher who asked to handle another grade (told to that teacher only). */
    public const TYPE_GRADES_APPROVED = 'Grades Approved';

    public const TYPE_GRADES_DECLINED = 'Grades Declined';

    /** The Repository (App\Services\RepositoryNotices): a teacher is told their activity is shared and when a parent gives it stars. */
    public const TYPE_ACTIVITY_SHARED = 'Activity Shared';

    public const TYPE_ACTIVITY_RATED = 'Activity Rated';

    /** Told to parents: a teacher shared a new activity for their child's grade. */
    public const TYPE_NEW_SHARED_ACTIVITY = 'New Shared Activity';

    /** The two a teacher reads under "Shared activities", apart from the messages about learners. */
    /** The license check (TeacherLicenseService): approved, one photo asked for again, or rejected with a reason. */
    public const TYPE_LICENSE_APPROVED = 'License Approved';

    public const TYPE_LICENSE_PHOTO = 'License Photo';

    public const TYPE_LICENSE_REJECTED = 'License Rejected';

    /** A plan was paid for, or is about to end (TeacherPlanService). */
    public const TYPE_PLAN = 'Plan';

    public const REPOSITORY_TYPES = [self::TYPE_ACTIVITY_SHARED, self::TYPE_ACTIVITY_RATED];

    protected $fillable = [
        'recipient_user_id',
        'learner_id',
        'type',
        'message',
        'is_read',
    ];

    protected function casts(): array
    {
        return [
            'is_read' => 'boolean',
            'timestamp' => 'datetime',
        ];
    }

    public function recipient(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(User::class, 'recipient_user_id');
    }

    public function learner(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Learner::class);
    }

    /**
     * Shared by every real event that notifies people about a Learner —
     * Learner Actor Prompt Step 6 (session summary + urgent-if-flagged,
     * from LearnerReadingController) and PlacementDiagnostic_Addition.txt
     * Step 7 (level-confirmed, from LearnerDiagnosticController) — one
     * place resolving "who actually needs to hear about this Learner,"
     * so those two call sites can't drift into two different answers.
     * $includeTeacher is false for the diagnostic case (Step 7 says
     * Parent(s) only — no Teacher is involved in a diagnostic at all).
     */
    /**
     * $parentMessage: what the child's parents read, when it differs from the teacher's sentence. A teacher reads the school's words
     * (reading levels such as Instructional); a parent reads the child's own four steps (Letter Explorer, Word Builder, Sentence
     * Reader, Story Reader). When it is null everyone reads $message.
     */
    public static function notifyForLearner(Learner $learner, string $type, string $message, bool $includeTeacher = true, ?int $exceptUserId = null, ?string $parentMessage = null): void
    {
        $teacherUserId = null;
        if ($includeTeacher && $learner->class_id !== null) {
            $teacherUserId = $learner->schoolClass?->teacher?->user_id;
        }

        // user id => the sentence that person reads
        $recipients = [];
        if ($teacherUserId) {
            $recipients[$teacherUserId] = $message;
        }
        foreach ($learner->parents()->get()->pluck('user_id') as $parentUserId) {
            // A person who is both (the same account cannot be) keeps the teacher's wording; otherwise a parent gets the parent's.
            $recipients[$parentUserId] ??= $parentMessage ?? $message;
        }

        foreach ($recipients as $userId => $text) {
            // The person who did the thing does not need telling about it.
            if ($exceptUserId !== null && (int) $userId === $exceptUserId) {
                continue;
            }

            self::create([
                'recipient_user_id' => $userId,
                'learner_id' => $learner->id,
                'type' => $type,
                'message' => $text,
            ]);
        }
    }
}
