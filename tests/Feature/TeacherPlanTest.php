<?php

namespace Tests\Feature;

use App\Models\ActivityGeneration;
use App\Models\Learner;
use App\Models\PlanPayment;
use App\Models\SchoolClass;
use App\Models\Teacher;
use App\Models\User;
use App\Services\TeacherActivityService;
use App\Services\TeacherPlanService;
use App\Support\LearnerCode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * Teacher plans (the panel's revision, December 2026; config/plans.php, TeacherPlanService): a verified teacher pays for a
 * plan (demo checkout, pretend money) and the plan's classes, seats and weekly generations are enforced on the server.
 */
class TeacherPlanTest extends TestCase
{
    use RefreshDatabase;

    private int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();
        config(['plans.required' => true]);
    }

    private function teacher(string $status = 'Active', ?string $plan = null): Teacher
    {
        $n = ++$this->seq;
        $u = User::create(['first_name' => "Juana{$n}", 'last_name' => 'Reyes', 'email' => "plan{$n}@example.com", 'password' => 'Passw0rd!', 'user_type' => 'Teacher']);
        $u->forceFill(['email_verified_at' => now()])->save();

        return Teacher::create(['user_id' => $u->id, 'school_name' => 'Sample ES', 'status' => $status, 'grades_handled' => ['Grade 1'], 'license_status' => $status === 'Active' ? 'approved' : null,
            'plan' => $plan, 'plan_ends_at' => $plan ? now()->addDays(30) : null]);
    }

    private function klass(Teacher $t, string $name = 'Rosal'): SchoolClass
    {
        return SchoolClass::create(['teacher_id' => $t->id, 'name' => $name, 'section' => $name, 'grade_level' => 'Grade 1', 'school_year' => SchoolClass::currentSchoolYear()]);
    }

    private function kid(?SchoolClass $c): Learner
    {
        return Learner::create(['learner_code' => LearnerCode::generate(), 'class_id' => $c?->id, 'first_name' => 'Mia', 'last_name' => 'Cruz', 'grade_level' => 'Grade 1', 'pin' => '1234', 'avatar_id' => 'A']);
    }

    public function test_a_verified_teacher_without_a_plan_is_still_locked(): void
    {
        $t = $this->teacher();
        $this->assertFalse($t->canTeach());

        $this->actingAs($t->user)->post(route('teacher.classes.store'), ['section' => 'Rosal', 'grade_level' => 'Grade 1', 'school_year' => SchoolClass::currentSchoolYear()])->assertSessionHas('unlock', 'locked');
        $this->assertDatabaseCount('classes', 0);
        $this->get(route('teacher.dashboard'))->assertOk()->assertSee('You are verified')->assertSee('data-start="plans"', false);

        $token = $t->user->createToken('phone')->plainTextToken;
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->postJson('/api/teacher/activities/generate', [])->assertStatus(422);
    }

    public function test_only_a_verified_teacher_can_pay_and_the_plan_runs_thirty_days(): void
    {
        $pending = $this->teacher('Pending');
        $this->actingAs($pending->user)->post(route('teacher.plan.pay'), ['plan' => 'plus', 'method' => 'GCash'])->assertSessionHasErrors('plan');
        $this->assertSame(0, PlanPayment::count());

        $t = $this->teacher();
        $this->actingAs($t->user)->post(route('teacher.plan.pay'), ['plan' => 'gold', 'method' => 'GCash'])->assertSessionHasErrors('plan');
        $this->post(route('teacher.plan.pay'), ['plan' => 'plus', 'method' => 'GCash'])->assertSessionHas('unlock', 'paid');

        $t->refresh();
        $this->assertTrue($t->canTeach());
        $this->assertSame('plus', $t->plan);
        $this->assertTrue($t->plan_ends_at->between(now()->addDays(29), now()->addDays(31)));
        $payment = PlanPayment::firstOrFail();
        $this->assertSame(['plus', '299.00', 'GCash'], [$payment->plan, $payment->amount, $payment->method]);
        $this->get(route('teacher.dashboard'))->assertOk()->assertSee('Generations this week')->assertSee('of 105');

        // After thirty days it locks again, and nothing is deleted.
        $this->klass($t);
        $this->travel(31)->days();
        $this->assertFalse($t->fresh()->canTeach());
        $this->assertDatabaseCount('classes', 1);
        $this->get(route('teacher.dashboard'))->assertSee('Your plan ended');
    }

    public function test_the_plan_holds_so_many_classes(): void
    {
        $t = $this->teacher('Active', 'starter');
        $this->klass($t);

        $this->actingAs($t->user)->post(route('teacher.classes.store'), ['section' => 'Second', 'grade_level' => 'Grade 1', 'school_year' => SchoolClass::currentSchoolYear()])
            ->assertSessionHasErrors('section');
        $this->assertDatabaseCount('classes', 1);
    }

    public function test_the_plan_holds_so_many_learners_and_nobody_is_removed(): void
    {
        config(['plans.plans.starter.seats' => 2]);
        $t = $this->teacher('Active', 'starter');
        $c = $this->klass($t);
        $this->kid($c);
        $this->kid($c);
        $third = $this->kid(null);

        $plans = app(TeacherPlanService::class);
        $this->assertNotNull($plans->seatRefusal($t));
        $this->actingAs($t->user)->postJson(route('teacher.classes.check-learner', $c), ['learner_code' => $third->learner_code])
            ->assertJsonPath('ok', false)->assertJsonPath('reason', 'seats');
        $this->assertNull($third->fresh()->class_id);
        $this->assertSame(2, $c->learners()->count());
    }

    public function test_generations_are_counted_each_week_and_a_failed_one_is_free(): void
    {
        config(['plans.plans.starter.generations' => 2]);
        $t = $this->teacher('Active', 'starter');
        $this->travelTo(now('Asia/Manila')->next('Wednesday')->setTime(10, 0)->utc());

        foreach ([ActivityGeneration::DONE, ActivityGeneration::FAILED, ActivityGeneration::DONE] as $status) {
            ActivityGeneration::create(['teacher_id' => $t->id, 'status' => $status, 'grade_level' => 'Grade 1', 'competency' => 'foundational_reading', 'activity_type' => 'word_reading', 'levels' => ['Easy' => 1]]);
        }

        $plans = app(TeacherPlanService::class);
        $this->assertSame(2, $plans->generationsUsed($t));
        $this->assertSame(0, $plans->usage($t)['generations']['left']);

        try {
            app(TeacherActivityService::class)->startGeneration($t, []);
            $this->fail('the week is used up');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('refill', $e->errors()['credits'][0]);
        }

        // Monday 12:00 AM, Philippine time, the week starts again.
        $this->travelTo(now('Asia/Manila')->next('Monday')->setTime(0, 1)->utc());
        $this->assertSame(0, $plans->generationsUsed($t));
        $this->assertNull($plans->generateRefusal($t));
    }
}
