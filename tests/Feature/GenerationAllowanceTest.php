<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\ActivityGeneration;
use App\Models\Notification;
use App\Models\Teacher;
use App\Models\User;
use App\Services\TeacherPlanService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * What the Activities page and the Generate window say about writing activities (December 2026 fix): with plans on they show
 * the plan's generations left this week, never "free credits", and sharing an activity is never offered as a way to get more
 * (it adds nothing). Locked teachers are told why and shown the next step. The phone's single number follows the plan too.
 */
class GenerationAllowanceTest extends TestCase
{
    use RefreshDatabase;

    private int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();
        config(['plans.required' => true]);
    }

    private function teacher(string $status = 'Active', ?string $plan = null, bool $planEnded = false): Teacher
    {
        $n = ++$this->seq;
        $u = User::create(['first_name' => "Rosa{$n}", 'last_name' => 'Lim', 'email' => "allow{$n}@example.com", 'password' => 'Passw0rd!', 'user_type' => 'Teacher']);
        $u->forceFill(['email_verified_at' => now()])->save();

        return Teacher::create([
            'user_id' => $u->id, 'school_name' => 'Sample ES', 'status' => $status, 'grades_handled' => ['Grade 1'],
            'license_status' => $status === 'Active' ? 'approved' : null,
            'plan' => $plan, 'plan_ends_at' => $plan ? ($planEnded ? now()->subDay() : now()->addDays(30)) : null,
        ]);
    }

    private function wrote(Teacher $t, int $times): void
    {
        for ($i = 0; $i < $times; $i++) {
            ActivityGeneration::create(['teacher_id' => $t->id, 'status' => ActivityGeneration::DONE, 'grade_level' => 'Grade 1', 'competency' => 'foundational_reading', 'activity_type' => 'word_reading', 'levels' => ['Easy' => 1]]);
        }
    }

    public function test_a_teacher_with_a_plan_sees_the_generations_left_and_no_free_credits(): void
    {
        $t = $this->teacher('Active', 'plus');
        $this->wrote($t, 3);

        $this->actingAs($t->user)->get(route('teacher.activities.index'))
            ->assertOk()
            ->assertSee('7 of 10 generations left')
            ->assertSee('Plus plan. Refills')
            ->assertDontSee('free credit')
            ->assertDontSee('No generations left');
    }

    public function test_a_used_up_week_says_so_and_offers_the_plan_never_sharing(): void
    {
        $t = $this->teacher('Active', 'starter');
        $this->wrote($t, 5);

        $this->actingAs($t->user)->get(route('teacher.activities.index'))
            ->assertOk()
            ->assertSee('0 of 5 generations left')
            ->assertSee('No generations left this week')
            ->assertSee('Your Starter plan gives 5 a week.')
            ->assertSee('Upgrade plan')
            ->assertSee("TBUnlock('plans')", false)
            ->assertDontSee('Share one')
            ->assertDontSee('earns you')
            ->assertDontSee('to earn 2');
    }

    public function test_a_teacher_who_cannot_write_yet_is_told_why_and_where_to_go(): void
    {
        $new = $this->teacher('Pending');
        $this->actingAs($new->user)->get(route('teacher.activities.index'))
            ->assertOk()
            ->assertSee('Locked until verified')
            ->assertSee('Writing activities is locked')
            ->assertSee('Verify my license')
            ->assertSee("TBUnlock('license')", false)
            ->assertSee('They unlock once your license is verified and you have a plan.')
            ->assertDontSee('free credit');

        $noPlan = $this->teacher('Active');
        $this->actingAs($noPlan->user)->get(route('teacher.activities.index'))
            ->assertOk()
            ->assertSee('No plan yet')
            ->assertSee('Choose a plan to write activities')
            ->assertSee("TBUnlock('plans')", false);

        $ended = $this->teacher('Active', 'starter', planEnded: true);
        $this->actingAs($ended->user)->get(route('teacher.activities.index'))
            ->assertOk()
            ->assertSee('Plan ended')
            ->assertSee('Your plan ended')
            ->assertSee('Renew plan');
    }

    public function test_the_allowance_and_the_phones_number_follow_the_plan(): void
    {
        $plans = app(TeacherPlanService::class);

        $t = $this->teacher('Active', 'plus');
        $this->wrote($t, 4);
        $this->assertSame(6, $plans->creditsLeft($t));
        $this->assertSame(['plan', false, 6], [$plans->allowance($t)['mode'], $plans->allowance($t)['out'], $plans->allowance($t)['left']]);

        // A teacher who may not write has nothing to write with, whatever the old free credits column says.
        $locked = $this->teacher('Pending');
        $locked->update(['free_generation_credits_remaining' => 2]);
        $this->assertSame(0, $plans->creditsLeft($locked->fresh()));
        $this->assertTrue($plans->allowance($locked->fresh())['out']);

        // The phone app gets the same number as the website.
        $token = $t->user->createToken('phone')->plainTextToken;
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson('/api/teacher/activities')->assertOk()->assertJsonPath('credits', 6);

        // With plans off (the test suite's default) the older free credits are shown, and sharing still adds none.
        config(['plans.required' => false]);
        $old = $this->teacher('Active');
        $old->update(['free_generation_credits_remaining' => 2]);
        $this->assertSame('credits', $plans->allowance($old->fresh())['mode']);
        $this->assertSame('2 free credits', $plans->allowance($old->fresh())['chip']);
        $this->assertSame(2, $plans->creditsLeft($old->fresh()));
    }

    public function test_the_share_window_does_not_promise_credits(): void
    {
        $t = $this->teacher('Active', 'plus');
        $activity = Activity::create([
            'created_by_teacher_id' => $t->id, 'grade_level' => 'Grade 1', 'competency' => 'foundational_reading', 'competency_label' => 'Foundational Reading',
            'activity_type' => 'word_reading', 'difficulty_tier' => 'Easy', 'ai_difficulty_tier' => 'Easy', 'title' => 'Easy Words', 'instructions' => 'Read.',
            'passage_text' => 'cat dog', 'word_count' => 2, 'status' => 'Approved',
        ]);

        $this->actingAs($t->user)->get(route('teacher.activities.window', $activity))
            ->assertOk()
            ->assertSee('An activity can be shared once.')
            ->assertDontSee('generation credits');
    }

    public function test_sharing_to_the_repository_adds_no_credits_generations_or_points(): void
    {
        $plans = app(TeacherPlanService::class);
        $t = $this->teacher('Active', 'starter');
        $t->update(['free_generation_credits_remaining' => 0]);
        $this->wrote($t, 5);
        $this->assertSame(0, $plans->creditsLeft($t));

        $make = fn (string $title) => Activity::create([
            'created_by_teacher_id' => $t->id, 'grade_level' => 'Grade 1', 'competency' => 'foundational_reading', 'competency_label' => 'Foundational Reading',
            'activity_type' => 'word_reading', 'difficulty_tier' => 'Easy', 'ai_difficulty_tier' => 'Easy', 'title' => $title, 'instructions' => 'Read.',
            'passage_text' => 'cat dog', 'word_count' => 2, 'status' => 'Approved',
        ]);
        $first = $make('Easy Words');
        $second = $make('More Easy Words');

        // The website, then the phone: both leave every count exactly as it was.
        $this->actingAs($t->user)->post(route('teacher.activities.share', $first), ['price_type' => 'Free'])->assertRedirect();
        $token = $t->user->createToken('phone')->plainTextToken;
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->postJson("/api/teacher/activities/{$second->id}/share", ['price_type' => 'Free'])->assertOk()->assertJsonPath('credits', 0);

        $this->assertTrue($first->fresh()->shared_to_repository && $second->fresh()->shared_to_repository);
        $t->refresh();
        $this->assertSame(0, (int) $t->free_generation_credits_remaining);
        $this->assertSame(5, $plans->generationsUsed($t));
        $this->assertSame(0, $plans->creditsLeft($t));
        $this->assertTrue($plans->allowance($t)['out']);
        $this->assertSame('0 of 5 generations left', $plans->allowance($t)['chip']);
        $this->assertSame(2, Notification::where('recipient_user_id', $t->user_id)->count(), 'one shared notice for each share');
        $this->assertSame(0, Notification::where('recipient_user_id', $t->user_id)->where('message', 'like', '%credit%')->count(), 'and none of them talks of credits');
    }

    public function test_the_welcome_window_stacks_its_two_buttons_and_does_not_put_the_ring_on_the_close_button(): void
    {
        $t = $this->teacher('Pending');

        $this->actingAs($t->user)->get(route('teacher.dashboard'))
            ->assertOk()
            ->assertSee('data-start="welcome"', false)
            ->assertSee('class="win-foot stack"', false)
            ->assertSee('Verify my license')
            ->assertSee('Look around first')
            ->assertSee('function park()', false);

        $css = file_get_contents(public_path('css/teacher-app.css'));
        $this->assertStringContainsString('.win-foot.stack{', $css);
        $this->assertStringContainsString('#unlockDlg .win-in:focus{ outline:0; }', $css);
    }
}
