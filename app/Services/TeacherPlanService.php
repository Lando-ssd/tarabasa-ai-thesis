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
        return SchoolClass::where('teacher_id', $teacher->id)->whereIn('school_year', app(\App\Support\SchoolYears::class)->openLabels($teacher->id));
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

    /**
     * What the Activities page and the Generate window say about writing activities, in one place so they follow the plan.
     * With plans on, the plan's weekly generations are the only allowance (sharing adds nothing); with plans off (the
     * test suite) the older free credits are shown, and sharing adds nothing there either.
     *
     * Keys: mode (plan|credits), out (Generate is closed), left (a number, or null when locked), chip (the short label by the
     * Generate button), use (the note by the Generate button inside the window), hint (a longer line for the chip's tooltip, or null), title and message (the banner when out), action
     * (a button for the banner as [label, view] where view is a view of the Unlock window, or null).
     *
     * @return array{mode: string, out: bool, left: ?int, chip: string, use: string, hint: ?string, title: string, message: string, action: ?array{label: string, view: string}}
     */
    public function allowance(Teacher $teacher): array
    {
        if (! $this->required()) {
            $n = max(0, (int) $teacher->free_generation_credits_remaining);

            return [
                'mode' => 'credits', 'out' => $n === 0, 'left' => $n,
                'chip' => $n.' free '.($n === 1 ? 'credit' : 'credits'), 'use' => 'Uses 1 free credit', 'hint' => null,
                'title' => 'No free credits left',
                'message' => $teacher->status === 'Active' ? 'Your free credits are used up.' : 'More free credits unlock once your school verification is approved.',
                'action' => null,
            ];
        }

        if (! $teacher->canTeach()) {
            $verified = $teacher->licenseState() === 'verified';
            $ended = $verified && $teacher->plan;
            [$label, $view] = match ($teacher->licenseState()) {
                'verified' => [$ended ? 'Renew plan' : 'Choose a plan', 'plans'],
                'review' => ['See where it is', 'waiting'],
                'resend' => ['Send the photo', 'resend'],
                'rejected' => ['Send it again', 'license'],
                default => ['Verify my license', 'license'],
            };

            return [
                'mode' => 'plan', 'out' => true, 'left' => null,
                'chip' => $ended ? 'Plan ended' : ($verified ? 'No plan yet' : 'Locked until verified'), 'use' => 'Uses 1 generation', 'hint' => null,
                'title' => $ended ? 'Your plan ended' : ($verified ? 'Choose a plan to write activities' : 'Writing activities is locked'),
                'message' => $ended
                    ? 'Renew your plan to write new activities. Your activities and classes are kept.'
                    : ($verified ? 'Every plan gives a number of AI generations each week.' : 'It opens once the Administrator has checked your license and you have chosen a plan.'),
                'action' => ['label' => $label, 'view' => $view],
            ];
        }

        $plan = $teacher->activePlan();
        $left = max(0, $plan['generations'] - $this->generationsUsed($teacher));
        $refill = $this->nextRefill()->format('l, F j');

        return [
            'mode' => 'plan', 'out' => $left === 0, 'left' => $left,
            'chip' => $left.' of '.$plan['generations'].' '.($plan['generations'] === 1 ? 'generation' : 'generations').' left',
            'use' => 'Uses 1 generation',
            'hint' => "{$plan['name']} plan. Refills {$refill}.",
            'title' => 'No generations left this week',
            'message' => "Your {$plan['name']} plan gives {$plan['generations']} a week. They refill on {$refill}. You can still assign and share the activities you approved.",
            'action' => ['label' => 'Upgrade plan', 'view' => 'plans'],
        ];
    }

    /** How many activity writings the teacher has left, for the phone app's single number: the plan's generations this week, or the older free credits. */
    public function creditsLeft(Teacher $teacher): int
    {
        return (int) ($this->allowance($teacher)['left'] ?? 0);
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
