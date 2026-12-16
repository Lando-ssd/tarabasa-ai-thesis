<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\Learner;
use App\Models\ReadingSession;
use App\Models\SchoolClass;
use App\Models\Teacher;
use App\Models\User;
use App\Services\ReadingProgression;
use App\Support\LearnerCode;
use App\Support\PhilIri;
use App\Support\ReadingLevel;
use App\Support\TeacherRoster;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The panel found the Phil-IRI word "Frustration" harsh beside a child's name (December 2026). A Teacher now sees "Emerging"
 * for that level. The word lives in config/reading_levels.php; the level's KEY ('frustration') and the numbers that decide it did
 * not change, so nothing stored changes. A Parent and a child never saw the word, and still do not.
 */
class ReadingLevelNamesTest extends TestCase
{
    use RefreshDatabase;

    private function kid(?SchoolClass $class, int $rung, array $extra = []): Learner
    {
        static $n = 0;
        $n++;

        return Learner::create($extra + [
            'learner_code' => LearnerCode::generate(), 'class_id' => $class?->id, 'first_name' => "Kid{$n}", 'last_name' => 'Cruz', 'grade_level' => 'Grade 1',
            'pin' => '1234', 'avatar_id' => 'A', 'mastery_level' => ReadingProgression::levelForRung($rung), 'reading_rung' => $rung,
        ]);
    }

    private function teacher(): array
    {
        $user = User::create(['first_name' => 'Ana', 'last_name' => 'Reyes', 'email' => 'names@example.com', 'password' => 'Passw0rd!', 'user_type' => 'Teacher']);
        $user->forceFill(['email_verified_at' => now()])->save();
        $teacher = Teacher::create(['user_id' => $user->id, 'school_name' => 'Rizal ES', 'employee_id' => 'N1', 'status' => 'Active', 'free_generation_credits_remaining' => 2, 'grades_handled' => ['Grade 1']]);

        return [$user, $teacher];
    }

    private function reading(Learner $kid, Teacher $teacher, ?int $before, ?int $after, int $daysAgo): ReadingSession
    {
        $activity = Activity::first() ?? Activity::create([
            'created_by_teacher_id' => $teacher->id, 'grade_level' => 'Grade 1', 'competency' => 'foundational_reading', 'competency_label' => 'Foundational Reading',
            'activity_type' => 'word_reading', 'difficulty_tier' => 'Easy', 'title' => 'Words', 'instructions' => 'Read.', 'passage_text' => 'cat dog pig hen cow bat', 'word_count' => 6, 'status' => 'Approved',
        ]);
        $row = ReadingSession::create([
            'learner_id' => $kid->id, 'activity_id' => $activity->id, 'session_type' => 'Practice', 'initiated_by' => 'Teacher', 'accuracy_percent' => 95,
            'level_before' => 'Beginning', 'level_after' => 'Developing', 'rung_before' => $before, 'rung_after' => $after,
        ]);
        $row->timestamp = now()->subDays($daysAgo);
        $row->save();

        return $row;
    }

    public function test_the_third_level_is_called_needs_support_and_the_other_three_words_are_unchanged(): void
    {
        $this->assertSame('Non-reader', ReadingLevel::bandShort('non'));
        $this->assertSame('Emerging', ReadingLevel::bandShort('frustration'));
        $this->assertSame('Instructional', ReadingLevel::bandShort('instructional'));
        $this->assertSame('Independent', ReadingLevel::bandShort('independent'));

        $this->assertSame('Emerging', ReadingLevel::bandLabel('frustration'));
        $this->assertSame('Instructional level', ReadingLevel::bandLabel('instructional'));
        $this->assertSame('Non-reader', ReadingLevel::bandLabel('non'));
        $this->assertSame('Not checked yet', ReadingLevel::bandLabel('unchecked'));
        $this->assertSame('Emerging', PhilIri::label('frustration'));

        $this->assertSame('Frustration', config('reading_levels.manual_word'), 'the manual\'s own word is kept so the adviser can see which level is meant');
    }

    public function test_the_level_word_is_not_the_alerts_word_for_a_child_who_needs_support(): void
    {
        // "Needs support" is the Alerts' own phrase (three low readings in a row). A level with the same name would mix up two different things.
        $this->assertNotSame('Needs support', config('reading_levels.names.frustration'));
        $this->assertNotContains('Needs support', array_values(config('reading_levels.names')));
    }

    public function test_the_keys_and_the_numbers_that_decide_the_level_did_not_change(): void
    {
        $this->assertSame(['non' => 0, 'frustration' => 1, 'instructional' => 2, 'independent' => 3], ReadingLevel::BAND_ORDER);
        $this->assertSame(['non', 'frustration', 'instructional', 'independent'], array_keys(config('reading_levels.names')));

        $this->assertSame('non', ReadingLevel::bandForRung(0));
        $this->assertSame('frustration', ReadingLevel::bandForRung(1));
        $this->assertSame('frustration', ReadingLevel::bandForRung(2));
        $this->assertSame('instructional', ReadingLevel::bandForRung(3));
        $this->assertSame('independent', ReadingLevel::bandForRung(5));

        // Phil-IRI Table 7 and Table 8 are exactly as before.
        $this->assertSame(['independent' => 97, 'instructional' => 90], config('diagnostic.check.word_reading'));
        $this->assertSame(['independent' => 80, 'instructional' => 59], config('diagnostic.check.comprehension'));
        $this->assertSame('frustration', PhilIri::wordBand(89.9));
        $this->assertSame('frustration', PhilIri::comprehensionBand(58.0));
    }

    public function test_changing_the_word_in_the_config_changes_every_place_that_shows_it(): void
    {
        config(['reading_levels.names.frustration' => 'Building up']);

        $this->assertSame('Building up', ReadingLevel::bandShort('frustration'));
        $this->assertSame('Building up', ReadingLevel::bandLabel('frustration'));
        $this->assertSame('Building up', PhilIri::label('frustration'));
        $this->assertSame('Non-reader and Building up', ReadingLevel::groupSub('support'));
    }

    public function test_the_group_that_needs_the_most_support_names_both_of_its_levels(): void
    {
        $this->assertSame('Non-reader and Emerging', ReadingLevel::groupSub('support'));
        $this->assertSame('Reads with some help', ReadingLevel::groupSub('instructional'));
        $this->assertSame('Reads on their own', ReadingLevel::groupSub('independent'));
        $this->assertSame('Needs most support', ReadingLevel::GROUPS['support']['title']);
    }

    public function test_the_phone_gets_the_level_word_and_its_key_so_a_change_of_word_cannot_break_the_groups(): void
    {
        $kid = $this->kid(null, 2);

        $row = TeacherRoster::learner($kid);

        $this->assertSame('Emerging', $row['level']);
        $this->assertSame('frustration', $row['levelBand']);
        $this->assertSame('non', TeacherRoster::learner($this->kid(null, 0))['levelBand']);
        $this->assertSame('independent', TeacherRoster::learner($this->kid(null, 5))['levelBand']);
    }

    public function test_the_phone_app_keeps_the_same_word_as_the_website(): void
    {
        $file = file_get_contents(base_path('mobile/src/teacher/levelBand.ts'));

        $this->assertStringContainsString("EMERGING_WORD = '".config('reading_levels.names.frustration')."'", $file, 'the phone keeps its own copy of the word; change both together');
    }

    public function test_the_teacher_screens_show_the_new_word_and_the_how_it_works_page_says_which_manual_level_it_is(): void
    {
        [$user, $teacher] = $this->teacher();
        $class = SchoolClass::create(['teacher_id' => $teacher->id, 'name' => 'Sampaguita', 'grade_level' => 'Grade 1', 'section' => 'A', 'group_tag' => null, 'school_year' => SchoolClass::currentSchoolYear()]);
        $this->kid($class, 2);

        $page = $this->actingAs($user)->get(route('teacher.classes.index'))->assertOk()->getContent();
        $this->assertStringContainsString('Emerging', $page);
        $this->assertStringNotContainsString('Frustration', $page, 'a teacher\'s class list no longer carries the manual\'s harsh word');

        $this->get(route('how-it-works'))->assertOk()
            ->assertSee('Emerging')
            ->assertSee("the manual's word: Frustration", false);
    }

    public function test_the_level_over_time_line_uses_the_teachers_words_not_the_old_three_tier_names(): void
    {
        [, $teacher] = $this->teacher();
        $kid = $this->kid(null, 3);
        $this->reading($kid, $teacher, 0, 1, 20);
        $this->reading($kid, $teacher, 1, 3, 2);

        $this->assertSame('Started at Non-reader, now Instructional.', $kid->fresh()->proficiencyTrajectorySummary());

        // A child checked before the current first check is named by the ladder step, as the chip beside their name is: on the
        // words step that chip already reads Emerging, so the line says so too.
        $other = $this->kid(null, 2);
        $this->reading($other, $teacher, 1, 2, 5);
        $this->assertSame('Started at Emerging, now Emerging.', $other->fresh()->proficiencyTrajectorySummary());
    }

    public function test_the_level_over_time_line_agrees_with_the_level_chip_for_a_child_the_new_check_placed(): void
    {
        [, $teacher] = $this->teacher();

        // A Grade 2 child the first check placed at Instructional (reading step 3), whom practice then moved to step 4. Step 4 is the
        // Grade 1 story: below the child's own grade, so the chip says Emerging (ReadingLevel::bandForGrade). The line must say the same.
        $kid = $this->kid(null, 4, ['grade_level' => 'Grade 2', 'reading_band' => 'instructional', 'reading_band_rung' => 3]);
        $this->reading($kid, $teacher, 3, 4, 2);
        $kid = $kid->fresh();

        $this->assertSame('Emerging', ReadingLevel::bandShort(ReadingLevel::band($kid)), 'the chip');
        $this->assertSame('Started at Instructional, now Emerging.', $kid->proficiencyTrajectorySummary());

        // Still where the check put the child: the line says the check's level at both ends.
        $same = $this->kid(null, 3, ['reading_band' => 'frustration', 'reading_band_rung' => 3]);
        $this->reading($same, $teacher, 3, 3, 2);
        $this->assertSame('Started at Emerging, now Emerging.', $same->fresh()->proficiencyTrajectorySummary());
    }

    public function test_readings_saved_before_the_steps_were_kept_still_show_the_stored_level(): void
    {
        [, $teacher] = $this->teacher();
        $kid = $this->kid(null, 3);
        $this->reading($kid, $teacher, null, null, 3);

        $this->assertSame('Started at Beginning, now Developing.', $kid->fresh()->proficiencyTrajectorySummary());
    }
}
