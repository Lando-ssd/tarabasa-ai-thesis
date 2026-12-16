<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\Learner;
use App\Models\PromotionRecord;
use App\Models\SchoolClass;
use App\Models\Teacher;
use App\Models\TeacherSchoolYear;
use App\Models\User;
use App\Support\LearnerCode;
use App\Support\SchoolYears;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * School years follow the two dates a teacher types (owner's decision, 2026-12-07): upcoming, running, move-up (the last 30 days),
 * ended (60 more days) and read-only. What a teacher may still do (change a class, give activities, release learners, delete) comes from
 * the state and is enforced on the server for the website and the phone alike. A class with no typed dates is estimated 1 June to 31 May.
 */
class SchoolYearTest extends TestCase
{
    use RefreshDatabase;

    private int $seq = 0;

    private function api(string $token): static
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($token);
    }

    /** @return array{0: User, 1: Teacher, 2: string} */
    private function teacher(string $status = 'Active'): array
    {
        $n = ++$this->seq;
        $user = User::create(['first_name' => 'Ana', 'last_name' => "Reyes{$n}", 'email' => "sy{$n}@example.com", 'password' => 'Passw0rd!', 'user_type' => 'Teacher']);
        $user->forceFill(['email_verified_at' => now()])->save();
        $teacher = Teacher::create(['user_id' => $user->id, 'school_name' => 'Rizal ES', 'employee_id' => "SY{$n}", 'status' => $status, 'free_generation_credits_remaining' => 2, 'grades_handled' => ['Grade 1', 'Grade 2']]);

        return [$user, $teacher, $user->createToken('mobile')->plainTextToken];
    }

    private function klass(Teacher $t, string $year, string $name = 'Sampaguita', string $grade = 'Grade 1'): SchoolClass
    {
        return SchoolClass::create(['teacher_id' => $t->id, 'name' => $name, 'grade_level' => $grade, 'section' => $name, 'school_year' => $year]);
    }

    private function kid(?SchoolClass $c, string $first = 'Mia', string $grade = 'Grade 1'): Learner
    {
        return Learner::create([
            'learner_code' => LearnerCode::generate(), 'class_id' => $c?->id, 'first_name' => $first, 'last_name' => 'Cruz', 'grade_level' => $grade,
            'pin' => '1234', 'avatar_id' => 'A', 'mastery_level' => 'Beginning', 'reading_rung' => 2,
        ]);
    }

    private function activity(Teacher $t): Activity
    {
        return Activity::create([
            'created_by_teacher_id' => $t->id, 'grade_level' => 'Grade 1', 'competency' => 'foundational_reading', 'competency_label' => 'Foundational Reading',
            'activity_type' => 'word_reading', 'difficulty_tier' => 'Easy', 'title' => 'Words', 'instructions' => 'Read.', 'passage_text' => 'cat dog', 'word_count' => 2, 'status' => 'Approved',
        ]);
    }

    private function on(string $day): void
    {
        $this->travelTo(Carbon::parse("{$day} 12:00", 'Asia/Manila'));
    }

    // ------------------------------------------------------------------------------------------------ the states

    public function test_a_year_moves_through_its_states_by_its_dates(): void
    {
        [, $t] = $this->teacher();
        $this->typeYear($t, '2026-2027', '2026-06-08', '2027-04-08');
        $class = $this->klass($t, '2026-2027');

        foreach ([
            '2026-06-07' => 'upcoming',
            '2026-06-08' => 'running',
            '2027-03-09' => 'running',
            '2027-03-10' => 'moveup',   // the last 30 days, the last day included
            '2027-04-08' => 'moveup',
            '2027-04-09' => 'ended',    // 60 more days
            '2027-06-07' => 'ended',
            '2027-06-08' => 'locked',
        ] as $day => $state) {
            $this->on($day);
            $this->assertSame($state, $class->fresh()->schoolYearState(), "on {$day}");
        }
    }

    public function test_what_a_teacher_may_do_follows_the_state(): void
    {
        [, $t] = $this->teacher();
        $this->typeYear($t, '2026-2027', '2026-06-08', '2027-04-08');
        $class = $this->klass($t, '2026-2027');

        // action => [upcoming, running, moveup, ended, locked]
        $expected = [
            'manage' => [true, true, true, false, false],
            'assign' => [false, true, true, false, false],
            'release' => [false, false, true, true, false],
            'receive' => [true, true, true, false, false],
            'edit_dates' => [true, true, true, true, false],
            'archive' => [true, true, true, true, false],
            'read' => [true, true, true, true, true],
        ];

        foreach (['2026-06-01', '2026-12-07', '2027-04-01', '2027-05-01', '2027-07-01'] as $i => $day) {
            $this->on($day);
            foreach ($expected as $action => $row) {
                $this->assertSame($row[$i], $class->fresh()->allows($action), "{$action} on {$day}");
            }
        }
    }

    public function test_a_year_without_typed_dates_is_estimated_from_1_june_to_31_may(): void
    {
        [, $t] = $this->teacher();
        $this->klass($t, '2026-2027');
        $this->on('2026-12-07');

        $summary = SchoolYears::make()->summary($t->id, '2026-2027');

        $this->assertTrue($summary['estimated']);
        $this->assertSame(['2026-06-01', '2027-05-31', 'running'], [$summary['starts_on'], $summary['ends_on'], $summary['state']]);

        $this->typeYear($t, '2026-2027', '2026-06-08', '2027-04-08');
        $this->assertFalse(SchoolYears::make()->summary($t->id, '2026-2027')['estimated']);
    }

    public function test_the_year_a_teacher_is_working_in_is_the_one_that_is_open_or_next(): void
    {
        [, $t] = $this->teacher();
        $this->typeYear($t, '2025-2026', '2025-06-16', '2026-03-31');
        $this->typeYear($t, '2026-2027', '2026-06-08', '2027-04-08');
        $this->klass($t, '2025-2026', 'Old');
        $this->klass($t, '2026-2027', 'New');
        $years = SchoolYears::make();

        $this->on('2026-12-07');
        $this->assertSame(['2026-2027'], $years->currentLabels($t->id));

        // Between two years: the next one to open, so a teacher can set up ahead.
        $this->on('2026-04-20');
        $this->assertSame(['2026-2027'], $years->currentLabels($t->id));

        // Only a year that just ended: that one, while it can still be read and its learners released.
        [, $only] = $this->teacher();
        $this->typeYear($only, '2025-2026', '2025-06-16', '2026-03-31');
        $this->assertSame(['2025-2026'], $years->currentLabels($only->id));
    }

    // ------------------------------------------------------------------------------------------------ typing the dates

    public function test_a_teacher_opens_a_class_by_typing_the_two_dates(): void
    {
        [$user, $t] = $this->teacher();
        $this->actingAs($user);
        $this->on('2026-12-07');

        $this->post(route('teacher.classes.store'), ['section' => 'Dahlia', 'grade_level' => 'Grade 1', 'starts_on' => '2027-06-14', 'ends_on' => '2028-04-07'])
            ->assertRedirect(route('teacher.classes.index', ['school_year' => '2027-2028']));

        $class = SchoolClass::firstWhere('name', 'Dahlia');
        $this->assertSame('2027-2028', $class->school_year);
        $this->assertSame(1, TeacherSchoolYear::where('teacher_id', $t->id)->count());
        $this->assertSame('upcoming', $class->schoolYearState(), 'a class can be set up before the year opens');

        // A second class of the same year picks it from the list: still one row.
        $this->post(route('teacher.classes.store'), ['section' => 'Rosal', 'grade_level' => 'Grade 2', 'school_year' => '2027-2028'])->assertRedirect();
        $this->assertSame(1, TeacherSchoolYear::where('teacher_id', $t->id)->count());
        $this->assertSame(2, SchoolClass::where('school_year', '2027-2028')->count());
    }

    public function test_the_dates_must_make_a_real_school_year(): void
    {
        [$user, $t] = $this->teacher();
        $this->actingAs($user);
        $this->typeYear($t, '2026-2027', '2026-06-08', '2027-04-08');
        $this->on('2026-12-07');
        $post = fn (array $dates) => $this->from('/x')->post(route('teacher.classes.store'), ['section' => 'Dahlia', 'grade_level' => 'Grade 1', ...$dates]);

        $post(['starts_on' => '2027-04-08', 'ends_on' => '2026-06-08'])->assertSessionHasErrors('ends_on');   // backwards
        $post(['starts_on' => '2026-06-08', 'ends_on' => '2028-04-08'])->assertSessionHasErrors('ends_on');   // two years long
        $post(['starts_on' => '2026-06-08', 'ends_on' => ''])->assertSessionHasErrors('ends_on');             // one date missing
        $post(['starts_on' => '2026-07-01', 'ends_on' => '2027-03-01'])->assertSessionHasErrors('ends_on');   // same year, other dates
        $post(['starts_on' => '2026-12-01', 'ends_on' => '2027-12-01'])->assertSessionHasErrors('ends_on');   // overlaps SY 2026-2027
        $this->assertSame(0, SchoolClass::where('name', 'Dahlia')->count());
        $this->assertSame(1, TeacherSchoolYear::count());
    }

    public function test_the_apps_own_estimated_dates_are_called_estimated_not_a_mistake(): void
    {
        [, $t] = $this->teacher();
        $years = SchoolYears::make();

        // What the Edit dates window opens with for a class whose dates were never typed: 1 June to 31 May.
        $own = $years->check($t->id, '2026-06-01', '2027-05-31');
        $this->assertTrue($own['ok']);
        $this->assertStringContainsString('estimated dates', $own['warn']);
        $this->assertStringNotContainsString('is long', $own['warn']);
        $this->assertSame('2026-2027', $own['label']);

        // Any other long year is still questioned.
        $long = $years->check($t->id, '2026-06-15', '2027-06-14');
        $this->assertStringContainsString('is long for a school year', $long['warn']);
    }

    public function test_a_year_a_little_short_is_a_warning_and_not_a_refusal(): void
    {
        [$user, $t] = $this->teacher();
        $years = SchoolYears::make();

        $short = $years->check($t->id, '2026-06-08', '2027-01-15');
        $this->assertTrue($short['ok']);
        $this->assertStringContainsString('days', $short['warn']);
        $this->assertSame('2026-2027', $short['label']);

        $usual = $years->check($t->id, '2026-06-08', '2027-04-08');
        $this->assertTrue($usual['ok']);
        $this->assertNull($usual['warn']);

        $this->actingAs($user)->getJson(route('teacher.school-years.check', ['starts_on' => '2026-06-08', 'ends_on' => '2027-04-08']))
            ->assertOk()->assertJsonPath('ok', true)->assertJsonPath('label', '2026-2027');
        $this->getJson(route('teacher.school-years.check', ['starts_on' => '2027-04-08', 'ends_on' => '2026-06-08']))->assertOk()->assertJsonPath('ok', false);
    }

    public function test_changing_the_dates_moves_every_class_of_the_year_and_keeps_its_name(): void
    {
        [$user, $t] = $this->teacher();
        $this->actingAs($user);
        $this->typeYear($t, '2026-2027', '2026-06-08', '2027-04-08');
        $one = $this->klass($t, '2026-2027', 'One');
        $two = $this->klass($t, '2026-2027', 'Two', 'Grade 2');
        $this->on('2026-12-07');
        $this->assertSame('running', $one->fresh()->schoolYearState());

        // The school moved the closing day to early January: the year is in its move-up window now, for both classes.
        $this->put(route('teacher.school-years.update', '2026-2027'), ['starts_on' => '2026-06-08', 'ends_on' => '2027-01-02'])->assertRedirect();
        $this->assertSame('moveup', $one->fresh()->schoolYearState());
        $this->assertSame('moveup', $two->fresh()->schoolYearState());
        $this->assertSame(1, TeacherSchoolYear::count());

        // The label is the year's name: dates that make another year are refused.
        $this->from('/x')->put(route('teacher.school-years.update', '2026-2027'), ['starts_on' => '2027-06-08', 'ends_on' => '2028-04-08'])->assertSessionHasErrors('ends_on');
        $this->assertSame('2027-01-02', TeacherSchoolYear::first()->ends_on->toDateString());
    }

    public function test_the_dates_of_a_year_that_ended_can_be_changed_but_not_once_it_is_read_only(): void
    {
        [$user, $t] = $this->teacher();
        $this->actingAs($user);
        $this->typeYear($t, '2026-2027', '2026-06-08', '2027-04-08');
        $this->klass($t, '2026-2027');

        $this->on('2027-04-20');
        $this->put(route('teacher.school-years.update', '2026-2027'), ['starts_on' => '2026-06-08', 'ends_on' => '2027-04-25'])->assertRedirect();
        $this->assertSame('2027-04-25', TeacherSchoolYear::first()->ends_on->toDateString());

        $this->on('2027-08-01');
        $this->from('/x')->put(route('teacher.school-years.update', '2026-2027'), ['starts_on' => '2026-06-08', 'ends_on' => '2027-09-01'])->assertSessionHasErrors('ends_on');
        $this->assertSame('2027-04-25', TeacherSchoolYear::first()->ends_on->toDateString());
    }

    public function test_one_teacher_cannot_change_another_teachers_year(): void
    {
        [$user] = $this->teacher();
        [, $other] = $this->teacher();
        $this->typeYear($other, '2026-2027', '2026-06-08', '2027-04-08');
        $this->klass($other, '2026-2027');

        $this->actingAs($user)->put(route('teacher.school-years.update', '2026-2027'), ['starts_on' => '2026-06-01', 'ends_on' => '2027-03-01'])->assertNotFound();
        $this->assertSame('2026-06-08', TeacherSchoolYear::where('teacher_id', $other->id)->first()->starts_on->toDateString());
    }

    // ------------------------------------------------------------------------------------------------ what each state allows (website)

    public function test_nothing_can_be_given_to_a_year_that_has_not_opened_and_nothing_changes_once_it_has_ended(): void
    {
        [$user, $t] = $this->teacher();
        $this->actingAs($user);
        $this->typeYear($t, '2026-2027', '2026-06-08', '2027-04-08');
        $class = $this->klass($t, '2026-2027');
        $kid = $this->kid(null);
        $mine = $this->kid($class, 'Ben');
        $act = $this->activity($t);
        $tail = substr(str_replace('-', '', $kid->learner_code), -5);

        // Before the first day: classes can be set up, activities cannot be given.
        $this->on('2026-06-01');
        $this->post(route('teacher.classes.assign-activity', $class), ['activity_id' => $act->id])->assertStatus(403);
        $this->post(route('teacher.classes.join-learner', $class), ['learner_code' => $tail])->assertRedirect();
        $this->assertSame($class->id, $kid->fresh()->class_id);

        // While it runs, everything is open.
        $this->on('2026-12-07');
        $this->post(route('teacher.classes.assign-activity', $class), ['activity_id' => $act->id])->assertRedirect();

        // After the last day: nothing changes. The only things still open are release, the dates and archiving.
        $this->on('2027-04-20');
        $this->put(route('teacher.classes.update', $class), ['section' => 'New', 'grade_level' => 'Grade 1'])->assertStatus(403);
        $this->post(route('teacher.classes.assign-activity', $class), ['activity_id' => $act->id])->assertStatus(403);
        $this->delete(route('teacher.classes.remove-learner', [$class, $mine]))->assertStatus(403);
        $this->assertSame($class->id, $mine->fresh()->class_id);
        $this->get(route('teacher.classes.index', ['school_year' => '2026-2027']))->assertOk()->assertSee('Ended')->assertSee('Edit dates');

        // Read only: even archiving the class is closed.
        $this->on('2027-08-01');
        $this->post(route('teacher.classes.archive', $class))->assertStatus(403);
        $this->assertNotNull(SchoolClass::find($class->id));
        $this->get(route('teacher.classes.index', ['school_year' => '2026-2027']))->assertOk()->assertSee('Read-only')->assertDontSee('data-open="yearDlg"', false);
    }

    public function test_a_class_of_a_year_that_just_ended_can_still_be_archived(): void
    {
        [$user, $t] = $this->teacher();
        $this->actingAs($user);
        $this->typeYear($t, '2026-2027', '2026-06-08', '2027-04-08');
        $class = $this->klass($t, '2026-2027');
        $this->on('2027-04-20');

        $this->post(route('teacher.classes.archive', $class))->assertRedirect();
        $this->assertNull(SchoolClass::find($class->id), 'hidden from every list');
        $this->assertNotNull(SchoolClass::withArchived()->find($class->id), 'but kept');
    }

    public function test_release_opens_only_in_the_move_up_window_and_a_while_after_the_last_day(): void
    {
        [$user, $t] = $this->teacher();
        $this->actingAs($user);
        $this->typeYear($t, '2026-2027', '2026-06-08', '2027-04-08');
        $class = $this->klass($t, '2026-2027');
        $kid = $this->kid($class);

        foreach (['2026-12-07', '2027-08-01'] as $day) {
            $this->on($day);
            $this->post(route('teacher.promotions.release', $kid))->assertStatus(403);
            $this->assertSame($class->id, $kid->fresh()->class_id, "on {$day}");
        }

        $this->on('2027-03-20');
        $this->get(route('teacher.promotions.index'))->assertOk()->assertSee($kid->first_name);
        $this->post(route('teacher.promotions.release', $kid))->assertRedirect();
        $this->assertNull($kid->fresh()->class_id);

        // Another learner, released a few days after the last day.
        $late = $this->kid($class, 'Late');
        $this->on('2027-04-12');
        $this->post(route('teacher.promotions.release', $late))->assertRedirect();
        $this->assertSame(2, PromotionRecord::count());
    }

    public function test_the_promotions_page_says_when_release_opens(): void
    {
        [$user, $t] = $this->teacher();
        $this->typeYear($t, '2026-2027', '2026-06-08', '2027-04-08');
        $this->kid($this->klass($t, '2026-2027'));
        $this->on('2026-12-07');

        $this->actingAs($user)->get(route('teacher.promotions.index'))->assertOk()->assertSee('Release opens Mar 10, 2027.');
    }

    public function test_a_learner_released_in_the_old_year_is_claimed_into_the_next_year_before_it_opens(): void
    {
        [$user, $t] = $this->teacher();
        $this->actingAs($user);
        $this->typeYear($t, '2026-2027', '2026-06-08', '2027-04-08');
        $this->typeYear($t, '2027-2028', '2027-06-14', '2028-04-07');
        $old = $this->klass($t, '2026-2027', 'One');
        $next = $this->klass($t, '2027-2028', 'Two', 'Grade 2');
        $kid = $this->kid($old);

        $this->on('2027-04-12');
        $this->post(route('teacher.promotions.release', $kid))->assertRedirect();
        $record = PromotionRecord::firstOrFail();

        $this->post(route('teacher.promotions.claim', $record), ['class_id' => $next->id])->assertRedirect();
        $this->assertSame([$next->id, 'Grade 2'], [$kid->fresh()->class_id, $kid->fresh()->grade_level]);
    }

    public function test_the_classes_page_shows_the_dates_and_where_the_year_stands(): void
    {
        [$user, $t] = $this->teacher();
        $this->typeYear($t, '2026-2027', '2026-06-08', '2027-04-08');
        $this->klass($t, '2026-2027');
        $this->actingAs($user);

        $this->on('2026-12-07');
        $this->get(route('teacher.classes.index'))->assertOk()->assertSee('Jun 8, 2026 to Apr 8, 2027')->assertSee('Current')->assertSee('days left')->assertSee('data-open="yearDlg"', false)->assertDontSee('Estimated');

        $this->on('2027-03-20');
        $this->get(route('teacher.classes.index'))->assertOk()->assertSee('Move-up open');

        // A class made before the dates existed is estimated, and says so.
        $this->on('2026-12-07');
        $this->klass($t, '2025-2026', 'Old');
        $this->get(route('teacher.classes.index', ['school_year' => '2025-2026']))->assertOk()->assertSee('Estimated');
    }

    public function test_the_new_class_window_offers_the_years_that_take_new_classes(): void
    {
        [$user, $t] = $this->teacher();
        $this->typeYear($t, '2026-2027', '2026-06-08', '2027-04-08');
        $this->typeYear($t, '2024-2025', '2024-06-03', '2025-03-31');
        $this->klass($t, '2026-2027');
        $this->klass($t, '2024-2025', 'Ancient');
        $this->on('2026-12-07');

        $page = $this->actingAs($user)->get(route('teacher.classes.index'))->assertOk()->getContent();

        $this->assertStringContainsString('SY 2026-2027 (Current)', $page);
        $this->assertStringContainsString('New school year', $page);
        $this->assertStringNotContainsString('SY 2024-2025 (', $page, 'a read only year takes no new class');
    }

    public function test_an_older_app_that_sends_only_a_label_works_for_a_year_that_is_not_over(): void
    {
        [$user] = $this->teacher();
        $this->actingAs($user);
        $this->on('2026-12-07');

        $this->post(route('teacher.classes.store'), ['section' => 'Dahlia', 'grade_level' => 'Grade 1', 'school_year' => '2026-2027'])->assertRedirect();
        $this->from('/x')->post(route('teacher.classes.store'), ['section' => 'Rosal', 'grade_level' => 'Grade 1', 'school_year' => '2019-2020'])->assertSessionHasErrors('school_year');
        $this->from('/x')->post(route('teacher.classes.store'), ['section' => 'Rosal', 'grade_level' => 'Grade 1', 'school_year' => 'banana'])->assertSessionHasErrors('school_year');
        $this->assertSame(1, SchoolClass::count());
    }

    // ------------------------------------------------------------------------------------------------ the phone API

    public function test_the_phone_gets_each_years_state_and_what_it_allows(): void
    {
        [, $t, $token] = $this->teacher();
        $this->typeYear($t, '2026-2027', '2026-06-08', '2027-04-08');
        $this->klass($t, '2026-2027');
        $this->klass($t, '2025-2026', 'Old');
        $this->on('2027-03-20');

        $res = $this->api($token)->getJson('/api/teacher/classes')->assertOk()
            ->assertJsonPath('schoolYear', '2026-2027')
            ->assertJsonPath('year.state', 'moveup')
            ->assertJsonPath('year.name', 'Move-up open')
            ->assertJsonPath('year.can.release', true)
            ->assertJsonPath('year.estimated', false)
            ->assertJsonPath('readOnly', false)
            ->assertJsonPath('yearInfo.2025-2026.estimated', true);
        $this->assertSame(['2026-2027', '2025-2026'], $res->json('years'));

        $this->api($token)->getJson('/api/teacher/classes?school_year=2025-2026')->assertOk()->assertJsonPath('year.state', 'locked')->assertJsonPath('readOnly', true);
        $this->api($token)->getJson('/api/teacher/classes?school_year=banana')->assertOk()->assertJsonPath('schoolYear', '2026-2027');
    }

    public function test_the_phone_makes_a_class_with_typed_dates_and_an_older_app_with_only_a_label_still_works(): void
    {
        [, $t, $token] = $this->teacher();
        $this->on('2026-12-07');

        $this->api($token)->postJson('/api/teacher/classes', ['grade_level' => 'Grade 1', 'section' => 'Dahlia', 'starts_on' => '2027-06-14', 'ends_on' => '2028-04-07'])
            ->assertCreated()->assertJsonPath('class.schoolYear', '2027-2028');
        $this->assertSame('2027-06-14', TeacherSchoolYear::where('teacher_id', $t->id)->first()->starts_on->toDateString());

        $this->api($token)->postJson('/api/teacher/classes', ['grade_level' => 'Grade 1', 'section' => 'Rosal', 'school_year' => '2026-2027'])->assertCreated();
        $this->api($token)->postJson('/api/teacher/classes', ['grade_level' => 'Grade 1', 'section' => 'Bad', 'starts_on' => '2027-06-14', 'ends_on' => '2027-01-01'])
            ->assertStatus(422)->assertJsonValidationErrors('ends_on');
        $this->api($token)->postJson('/api/teacher/classes', ['grade_level' => 'Grade 1', 'section' => 'Bad'])->assertStatus(422)->assertJsonValidationErrors('school_year');
    }

    public function test_the_phone_checks_and_changes_the_dates(): void
    {
        [, $t, $token] = $this->teacher();
        $this->typeYear($t, '2026-2027', '2026-06-08', '2027-04-08');
        $this->klass($t, '2026-2027');
        $this->on('2026-12-07');

        $this->api($token)->getJson('/api/teacher/school-years/check?starts_on=2027-04-08&ends_on=2026-06-08')->assertOk()->assertJsonPath('ok', false);
        $this->api($token)->getJson('/api/teacher/school-years/check?starts_on=2026-06-08&ends_on=2027-04-08&school_year=2026-2027')->assertOk()->assertJsonPath('ok', true);

        $this->api($token)->putJson('/api/teacher/school-years/2026-2027', ['starts_on' => '2026-06-08', 'ends_on' => '2027-01-02'])
            ->assertOk()->assertJsonPath('year.state', 'moveup')->assertJsonPath('year.ends_on', '2027-01-02');
        $this->api($token)->putJson('/api/teacher/school-years/2026-2027', ['starts_on' => '2027-06-08', 'ends_on' => '2028-04-08'])->assertStatus(422);
        $this->api($token)->putJson('/api/teacher/school-years/2030-2031', ['starts_on' => '2030-06-08', 'ends_on' => '2031-04-08'])->assertNotFound();
    }

    public function test_the_phone_buttons_follow_the_year(): void
    {
        [, $t, $token] = $this->teacher();
        $this->typeYear($t, '2026-2027', '2026-06-08', '2027-04-08');
        $class = $this->klass($t, '2026-2027');
        $kid = $this->kid($class);

        $this->on('2026-12-07');
        $this->api($token)->getJson("/api/teacher/classes/{$class->id}")->assertOk()->assertJsonPath('canAdd', true)->assertJsonPath('canArchive', true);

        $this->on('2027-04-20');
        $this->api($token)->getJson("/api/teacher/classes/{$class->id}")->assertOk()->assertJsonPath('canAdd', false)->assertJsonPath('canArchive', true)->assertJsonPath('year.state', 'ended');
        $this->api($token)->getJson("/api/teacher/classes/{$class->id}/learners/{$kid->id}")->assertOk()->assertJsonPath('canMove', false)->assertJsonPath('canRemove', false);
        $this->api($token)->deleteJson("/api/teacher/classes/{$class->id}/learners/{$kid->id}")->assertStatus(403);

        $this->on('2027-08-01');
        $this->api($token)->getJson("/api/teacher/classes/{$class->id}")->assertOk()->assertJsonPath('canArchive', false);
        $this->api($token)->postJson("/api/teacher/classes/{$class->id}/archive")->assertStatus(403);
    }

    public function test_the_phone_promotions_open_release_only_in_the_window(): void
    {
        [, $t, $token] = $this->teacher();
        $this->typeYear($t, '2026-2027', '2026-06-08', '2027-04-08');
        $class = $this->klass($t, '2026-2027');
        $kid = $this->kid($class);

        $this->on('2026-12-07');
        $this->assertSame([], $this->api($token)->getJson('/api/teacher/promotions')->assertOk()->json('release'));
        $this->api($token)->postJson("/api/teacher/promotions/{$kid->id}/release")->assertStatus(403);

        $this->on('2027-03-20');
        $this->assertCount(1, $this->api($token)->getJson('/api/teacher/promotions')->assertOk()->json('release'));
        $this->api($token)->postJson("/api/teacher/promotions/{$kid->id}/release")->assertOk();
    }
}
