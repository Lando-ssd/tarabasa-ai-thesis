<?php

namespace App\Services;

use App\Models\ActivityGeneration;
use App\Models\Learner;
use App\Models\Notification;
use App\Models\PlanPayment;
use App\Models\SchoolClass;
use App\Models\Teacher;
use App\Support\LearnerClock;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Teacher plans (the panel's revision, December 2026; config/plans.php). A verified teacher pays for one plan at a time
 * (the demo checkout only: pretend money). The plan sets three limits, all checked here on the server for the website and
 * the phone alike:
 *   - classes: classes of this school year and later,
 *   - seats: learners in those classes,
 *   - generations: presses of Generate since Monday 12:00 AM, Philippine time (a failed one is not counted).
 * With config('plans.required') off (the test suite), none of this applies and the older free credits rule does.
 */
class TeacherPlanService
{
    public function required(): bool
    {
        return (bool) config('plans.required');
    }

    public function payRules(): array
    {
        return [
            'plan' => ['required', 'string', Rule::in(array_keys(config('plans.plans')))],
            'method' => ['required', 'string', Rule::in(config('plans.methods'))],
        ];
    }

    /**
     * The demo checkout: records the payment and starts the plan for config('plans.days') days from now. Choosing a plan
     * while one is running starts the new one now, with a fresh period (said on the screen). Only a verified teacher pays.
     */
    public function pay(Teacher $teacher, string $planKey, string $method): PlanPayment
    {
        if ($teacher->status !== 'Active') {
            throw ValidationException::withMessages(['plan' => 'Your license must be verified before you choose a plan.']);
        }

        $plan = config('plans.plans.'.$planKey);
        abort_unless($plan && in_array($method, config('plans.methods'), true), 422);

        return DB::transaction(function () use ($teacher, $planKey, $plan, $method) {
            $start = now();
            $end = now()->addDays((int) config('plans.days'));

            $payment = PlanPayment::create([
                'teacher_id' => $teacher->id,
                'plan' => $planKey,
                'amount' => $plan['price'],
                'method' => $method,
                'reference' => 'TB-P-'.strtoupper(Str::random(10)),
                'period_start' => $start,
                'period_end' => $end,
                'created_at' => $start,
            ]);

            $teacher->update(['plan' => $planKey, 'plan_ends_at' => $end]);

            Notification::create([
                'recipient_user_id' => $teacher->user_id,
                'type' => Notification::TYPE_PLAN,
                'message' => "Your {$plan['name']} plan started (demo payment, pretend money). It runs until ".$end->timezone(LearnerClock::timezone())->format('F j, Y').'.',
            ]);

            return $payment;
        });
    }

    /** Monday 12:00 AM of this week, Philippine time, as the app's own time (UTC). */
    public function weekStart(): CarbonInterface
    {
        return now(LearnerClock::timezone())->startOfWeek(CarbonInterface::MONDAY)->utc();
    }

    public function nextRefill(): CarbonInterface
    {
        return now(LearnerClock::timezone())->startOfWeek(CarbonInterface::MONDAY)->addWeek();
    }

    public function generationsUsed(Teacher $teacher): int
    {
        return ActivityGeneration::where('teacher_id', $teacher->id)
            ->where('created_at', '>=', $this->weekStart())
            ->where('status', '!=', ActivityGeneration::FAILED)
            ->count();
    }

    /** Generations used on each day of this week, Monday first (for the week strip on Home). */
    public function generationsByDay(Teacher $teacher): array
    {
        $days = array_fill(0, 7, 0);
        ActivityGeneration::where('teacher_id', $teacher->id)
            ->where('created_at', '>=', $this->weekStart())
            ->where('status', '!=', ActivityGeneration::FAILED)
            ->pluck('created_at')
            ->each(function ($at) use (&$days) {
                $days[$at->timezone(LearnerClock::timezone())->dayOfWeekIso - 1]++;
            });

        return $days;
    }

    private function currentClasses(Teacher $teacher)
    {
        return SchoolClass::where('teacher_id', $teacher->id)->where('school_year', '>=', SchoolClass::currentSchoolYear());
    }

    public function classesUsed(Teacher $teacher): int
    {
        return $this->currentClasses($teacher)->count();
    }

    public function seatsUsed(Teacher $teacher): int
    {
        return Learner::whereIn('class_id', $this->currentClasses($teacher)->pluck('id'))->count();
    }

    /** The plan and what is left, for Home, Profile and the phone app. Null without a plan. */
    public function usage(Teacher $teacher): ?array
    {
        $plan = $teacher->activePlan();

        if (! $plan) {
            return null;
        }

        $used = $this->generationsUsed($teacher);

        return [
            'key' => $plan['key'],
            'name' => $plan['name'],
            'price' => $plan['price'],
            'endsAt' => $plan['ends_at'],
            'classes' => ['used' => $this->classesUsed($teacher), 'of' => $plan['classes']],
            'seats' => ['used' => $this->seatsUsed($teacher), 'of' => $plan['seats']],
            'generations' => ['used' => $used, 'of' => $plan['generations'], 'left' => max(0, $plan['generations'] - $used)],
            'refill' => $this->nextRefill(),
            'byDay' => $this->generationsByDay($teacher),
        ];
    }

    /** Why this teacher may not press Generate now, or null. */
    public function generateRefusal(Teacher $teacher): ?string
    {
        if (! $this->required()) {
            return null;
        }

        if (! $teacher->canTeach()) {
            return $teacher->status === 'Active'
                ? 'Choose a plan to write activities with AI.'
                : 'Writing activities opens once your license is verified and you have a plan.';
        }

        $plan = $teacher->activePlan();
        if ($this->generationsUsed($teacher) >= $plan['generations']) {
            return "That is this week's {$plan['generations']} generations. They refill on ".$this->nextRefill()->format('l, F j').'. You can still assign and share the activities you approved.';
        }

        return null;
    }

    /** Why this teacher may not open another class, or null. */
    public function classRefusal(Teacher $teacher): ?string
    {
        if (! $this->required() || ! $plan = $teacher->activePlan()) {
            return null;
        }

        if ($this->classesUsed($teacher) >= $plan['classes']) {
            return "Your {$plan['name']} plan holds {$plan['classes']} ".($plan['classes'] === 1 ? 'class' : 'classes').'. Choose a bigger plan to open another.';
        }

        return null;
    }

    /** Why this teacher may not add another learner, or null. Nobody already in a class is ever removed. */
    public function seatRefusal(Teacher $teacher): ?string
    {
        if (! $this->required() || ! $plan = $teacher->activePlan()) {
            return null;
        }

        if ($this->seatsUsed($teacher) >= $plan['seats']) {
            return "All {$plan['seats']} learner seats of your {$plan['name']} plan are used. Choose a bigger plan to add more learners.";
        }

        return null;
    }
}
