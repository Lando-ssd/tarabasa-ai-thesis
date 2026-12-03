<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class Teacher extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'user_id',
        'school_name',
        'employee_id',
        'status',
        'free_generation_credits_remaining',
        'grades_handled',
        'rejection_reason',
        'grades_requested',
        'grades_requested_at',
        'grades_request_note',
        'license_status',
        'license_no',
        'license_valid_until',
        'license_sent_at',
        'license_decided_at',
        'license_note',
        'plan',
        'plan_ends_at',
        'welcomed_at',
    ];

    protected function casts(): array
    {
        // The grades this Teacher handles, e.g. ["Grade 1"] or ["Grade 1","Grade 2"] (one class per grade, never mixed).
        // null means every grade (accounts made before this was asked).
        return [
            'grades_handled' => 'array', 'grades_requested' => 'array', 'grades_requested_at' => 'datetime',
            'license_valid_until' => 'date', 'license_sent_at' => 'datetime', 'license_decided_at' => 'datetime',
            'plan_ends_at' => 'datetime', 'welcomed_at' => 'datetime',
        ];
    }

    /**
     * Validation rules for the "which grades do you handle" question, shared by sign up and
     * Profile. The mode (one grade, or several grades, a separate class for each) and the ticked grades are
     * both checked on the server, never only in the form.
     */
    public static function gradeRules(): array
    {
        return [
            'grades_mode' => ['required', Rule::in(['single', 'multi'])],
            'grades_handled' => ['required', 'array', 'min:1'],
            'grades_handled.*' => ['string', Rule::in(['Grade 1', 'Grade 2', 'Grade 3'])],
        ];
    }

    /** One grade means exactly one; "more than one" means two or more. Returns the grades in order, no repeats. */
    public static function gradesFromValidated(array $validated): array
    {
        $grades = array_values(array_intersect(['Grade 1', 'Grade 2', 'Grade 3'], $validated['grades_handled']));

        if ($validated['grades_mode'] === 'single' && count($grades) !== 1) {
            throw ValidationException::withMessages(['grades_handled' => 'Pick the one grade you handle.']);
        }

        if ($validated['grades_mode'] === 'multi' && count($grades) < 2) {
            throw ValidationException::withMessages(['grades_handled' => 'Tick at least two grades, or choose One grade.']);
        }

        return $grades;
    }

    /** Grades this Teacher may open a class for. */
    public function gradesAllowed(): array
    {
        $all = ['Grade 1', 'Grade 2', 'Grade 3'];

        return $this->grades_handled ? array_values(array_intersect($all, $this->grades_handled)) : $all;
    }

    /** Grades the Admin has not confirmed yet: what an approved teacher asked to add, or an empty list when nothing is open. */
    public function gradesPending(): array
    {
        return $this->grades_requested ? array_values(array_intersect(['Grade 1', 'Grade 2', 'Grade 3'], $this->grades_requested)) : [];
    }

    /**
     * The Admin's latest answer about grades, kept as a notice for 30 days, so a teacher who comes back to Profile (website or phone) can see
     * what was decided and why. Null when there is none.
     */
    public function latestGradeDecision(): ?array
    {
        $n = Notification::where('recipient_user_id', $this->user_id)
            ->whereIn('type', [Notification::TYPE_GRADES_APPROVED, Notification::TYPE_GRADES_DECLINED])
            ->where('timestamp', '>=', now()->subDays(30))
            ->orderByDesc('id')
            ->first();

        return $n ? ['approved' => $n->type === Notification::TYPE_GRADES_APPROVED, 'message' => $n->message, 'at' => $n->timestamp?->toIso8601String()] : null;
    }

    /** The open request for more grades as a small array for the phone app and the screens, or null. */
    public function gradeRequestPayload(): ?array
    {
        if ($this->gradesPending() === []) {
            return null;
        }

        return [
            'grades' => $this->gradesPending(),
            'added' => array_values(array_diff($this->gradesPending(), $this->gradesAllowed())),
            'note' => $this->grades_request_note,
            'requestedAt' => $this->grades_requested_at?->toIso8601String(),
        ];
    }

    /**
     * Where the license check stands, in one word the screens use: 'none' (nothing sent yet), 'review' (the Admin is
     * checking), 'resend' (the Admin asked for one photo again), 'rejected', or 'verified' (approved, now or before
     * licenses were asked for). The teacher's status stays the gate the rest of the app knows: Active only when verified.
     */
    public function licenseState(): string
    {
        return match (true) {
            $this->status === 'Active' => 'verified',
            $this->status === 'Rejected' => 'rejected',
            in_array($this->license_status, ['review', 'resend'], true) => $this->license_status,
            default => 'none',
        };
    }

    /** The plan the teacher is paying for right now (config/plans.php plus its key and end), or null. */
    public function activePlan(): ?array
    {
        $plan = $this->plan ? config('plans.plans.'.$this->plan) : null;

        if (! $plan || ! $this->plan_ends_at || $this->plan_ends_at->isPast()) {
            return null;
        }

        return $plan + ['key' => $this->plan, 'ends_at' => $this->plan_ends_at];
    }

    /**
     * May this teacher work with real learners and the AI writer? A verified license, and a plan when plans are switched
     * on (config/plans.php). Every gated action asks this on the server (EnsureTeacherIsActive and the services).
     */
    public function canTeach(): bool
    {
        return $this->status === 'Active' && (! config('plans.required') || $this->activePlan() !== null);
    }

    public function licenseDocuments(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(LicenseDocument::class);
    }

    public function user(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function classes(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(SchoolClass::class);
    }
}
