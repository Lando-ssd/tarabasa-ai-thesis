<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\ActivityGeneration;
use App\Models\Learner;
use App\Models\ReadingSession;
use App\Models\SchoolClass;
use App\Models\Teacher;
use App\Models\User;
use App\Support\GenerationBasis;
use App\Support\LearnerCode;
use App\Support\SkillGrades;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * Each grade writes its own skills (the panel's note, approved 2026-12-05): Grade 1 Foundational Reading only, Grade 2 adds
 * Reading Fluency, Grade 3 adds Reading Comprehension. Checked on the server for the website and the phone, shown in the
 * Generate window, and the Grade 1 word lists follow the generator's own rules (3 letter words, new word ranges).
 */
class GenerateSkillGradesTest extends TestCase
{
    use RefreshDatabase;

    private int $seq = 0;

    private function teacher(array $grades = ['Grade 1', 'Grade 2', 'Grade 3']): array
    {
        $n = ++$this->seq;
        $u = User::create(['first_name' => 'Lia', 'last_name' => "Skill{$n}", 'email' => "skill{$n}@example.com", 'password' => 'Passw0rd!', 'user_type' => 'Teacher']);
        $u->forceFill(['email_verified_at' => now()])->save();
        $t = Teacher::create(['user_id' => $u->id, 'school_name' => 'Rizal ES', 'status' => 'Active', 'free_generation_credits_remaining' => 5, 'grades_handled' => $grades]);

        return [$u, $t];
    }

    private function ask(string $grade, string $competency, string $type): array
    {
        return ['grade_level' => $grade, 'competency' => $competency, 'activity_type' => $type, 'levels' => ['Easy' => 1, 'Medium' => 0, 'Hard' => 0]];
    }

    public function test_the_rule_reads_the_config(): void
    {
        $this->assertTrue(SkillGrades::allows(1, 'foundational_reading'));
        $this->assertFalse(SkillGrades::allows(1, 'reading_fluency'));
        $this->assertFalse(SkillGrades::allows(1, 'reading_comprehension'));
        $this->assertTrue(SkillGrades::allows(2, 'reading_fluency'));
        $this->assertFalse(SkillGrades::allows(2, 'reading_comprehension'));
        $this->assertTrue(SkillGrades::allows(3, 'reading_comprehension'));
        $this->assertSame('Reading Fluency starts in Grade 2.', SkillGrades::refusal('Grade 1', 'reading_fluency'));
        $this->assertSame('Reading Comprehension starts in Grade 3.', SkillGrades::refusal('Grade 2', 'reading_comprehension'));
        $this->assertNull(SkillGrades::refusal('Grade 3', 'reading_comprehension'));
    }

    public function test_the_website_refuses_a_skill_the_grade_does_not_write_and_takes_one_it_does(): void
    {
        Queue::fake();
        [$u] = $this->teacher();
        $this->actingAs($u);

        $this->from(route('teacher.activities.index'))->post(route('teacher.activities.generate'), $this->ask('Grade 1', 'reading_fluency', 'sentence_reading'))
            ->assertSessionHasErrors(['competency' => 'Reading Fluency starts in Grade 2.']);
        $this->from(route('teacher.activities.index'))->post(route('teacher.activities.generate'), $this->ask('Grade 2', 'reading_comprehension', 'reading_comprehension'))
            ->assertSessionHasErrors(['competency' => 'Reading Comprehension starts in Grade 3.']);
        $this->assertSame(0, ActivityGeneration::count());

        $this->post(route('teacher.activities.generate'), $this->ask('Grade 3', 'reading_comprehension', 'reading_comprehension'))->assertSessionHasNoErrors();
        $this->assertSame(1, ActivityGeneration::count());
    }

    public function test_the_phone_gets_the_same_refusal_and_the_first_grade_of_each_skill(): void
    {
        Queue::fake();
        [$u] = $this->teacher();
        $token = $u->createToken('phone')->plainTextToken;

        $this->withToken($token)->postJson('/api/teacher/activities/generate', $this->ask('Grade 1', 'reading_comprehension', 'passage_reading'))
            ->assertStatus(422)->assertJsonValidationErrors(['competency']);
        $this->withToken($token)->postJson('/api/teacher/activities/generate', $this->ask('Grade 2', 'reading_fluency', 'sentence_reading'))->assertStatus(202);

        $options = $this->withToken($token)->getJson('/api/teacher/activities/generate-options')->assertOk();
        $from = collect($options->json('competencies'))->pluck('fromGrade', 'key')->all();
        $this->assertSame(['foundational_reading' => 1, 'reading_fluency' => 2, 'reading_comprehension' => 3], $from);
        $options->assertJsonPath('shapes.1.word_reading.0', 'Letters or 3 letter words')
            ->assertJsonPath('bands.word_reading.1.easy', [4, 5]);
    }

    public function test_the_window_shows_closed_skills_with_their_grade_and_one_grade_as_plain_text(): void
    {
        [$u] = $this->teacher(['Grade 1']);
        $this->actingAs($u)->get(route('teacher.activities.index', ['generate' => 1]))
            ->assertOk()
            ->assertSee('<span class="gs-fixed">Grade 1</span>', false)
            ->assertDontSee('data-g-grade=', false)
            ->assertSee('From Grade 2')
            ->assertSee('From Grade 3')
            ->assertSee('Add a topic or notes');
        $html = $this->actingAs($u)->get(route('teacher.activities.index', ['generate' => 1]))->getContent();
        $this->assertMatchesRegularExpression('/data-g-skill="reading_fluency"[^>]*disabled/', $html);
        $this->assertDoesNotMatchRegularExpression('/data-g-skill="foundational_reading"[^>]*disabled/', $html);

        [$u3] = $this->teacher(['Grade 2', 'Grade 3']);
        $this->actingAs($u3)->get(route('teacher.activities.index', ['generate' => 1]))
            ->assertOk()
            ->assertSee('data-g-grade="Grade 2"', false)
            ->assertSee('data-g-grade="Grade 3"', false);
    }

    public function test_grade_1_word_ranges_and_word_lines_follow_the_generator(): void
    {
        $this->assertSame(['easy' => [4, 5], 'medium' => [6, 7], 'hard' => [8, 10]], config('activity_levels.bands.word_reading.1'));
        $this->assertSame(['easy' => [4, 5], 'medium' => [6, 7], 'hard' => [8, 10]], config('activity_levels.bands.sight_word_reading.1'));
        $this->assertSame(['easy' => [10, 12], 'medium' => [13, 16], 'hard' => [17, 20]], config('activity_levels.bands.sentence_reading.1'));
        // Grades 2 and 3 did not change.
        $this->assertSame(['easy' => [6, 8], 'medium' => [9, 12], 'hard' => [13, 16]], config('activity_levels.bands.word_reading.2'));

        $this->assertSame('Letters or 3 letter words', SkillGrades::shapes(1, 'word_reading')[0]);
        $this->assertNull(SkillGrades::shapes(1, 'sentence_reading'));
        $this->assertNull(SkillGrades::shapes(2, 'sight_word_reading'));
        $this->assertNotNull(SkillGrades::shapes(3, 'passage_reading'));

        foreach (['cat', 'sun', 'PIG', 'hen'] as $w) {
            $this->assertTrue(SkillGrades::gradeOneWord($w), $w);
        }
        foreach (['the', 'my', 'was', 'son', 'put', 'car', 'cow', 'dogs', 'a', 'sunset'] as $w) {
            $this->assertFalse(SkillGrades::gradeOneWord($w), $w);
        }
    }

    public function test_a_grade_1_class_sends_only_the_missed_words_its_lists_may_hold(): void
    {
        [, $t] = $this->teacher();
        $class = SchoolClass::create(['teacher_id' => $t->id, 'name' => 'Sampaguita', 'grade_level' => 'Grade 1', 'section' => 'A', 'school_year' => SchoolClass::currentSchoolYear()]);
        $activity = Activity::create(['created_by_teacher_id' => null, 'grade_level' => 'Grade 1', 'competency' => 'foundational_reading', 'competency_label' => 'Foundational Reading', 'activity_type' => 'word_reading', 'title' => 'Plain', 'instructions' => 'Read.', 'passage_text' => 'pig hen the my', 'reference_text' => 'pig hen the my', 'word_count' => 4, 'status' => 'Approved', 'difficulty_tier' => 'Easy']);

        foreach (['Ana', 'Ben'] as $first) {
            $kid = Learner::create(['learner_code' => LearnerCode::generate(), 'class_id' => $class->id, 'first_name' => $first, 'last_name' => 'Cruz', 'grade_level' => 'Grade 1', 'pin' => '1234', 'avatar_id' => 'A', 'mastery_level' => 'Beginning', 'reading_rung' => 1]);
            $feedback = array_map(fn ($w) => ['reference' => $w, 'spoken' => 'x', 'status' => 'substitution'], ['pig', 'hen', 'the', 'my']);
            for ($i = 0; $i < 3; $i++) {
                $row = ReadingSession::create(['learner_id' => $kid->id, 'activity_id' => $activity->id, 'session_type' => 'Practice', 'initiated_by' => 'Teacher', 'accuracy_percent' => 50, 'word_feedback' => $feedback]);
                $row->timestamp = now()->subDays($i + 1);
                $row->save();
            }
        }

        $basis = GenerationBasis::forClass($class, 'word_reading');
        $said = implode(' ', $basis['lines']);

        $this->assertStringContainsString('Words several learners missed: pig, hen.', $said);
        $this->assertStringContainsString('Words the children missed and should meet again: pig, hen.', $basis['note']);

        // The Generate window shows the same findings as short facts (few words, owner 2026-12-05).
        $facts = collect($basis['facts'])->pluck('v', 'k')->all();
        $this->assertSame('2 of 2 learners', $facts['Readings']);
        $this->assertSame('pig, hen', $facts['Missed']);
        $this->assertArrayHasKey('Fits', $facts);

        // The website and the phone read them from the same address.
        $this->actingAs($t->user)->getJson(route('teacher.activities.basis', ['class_id' => $class->id, 'grade_level' => 'Grade 1', 'activity_type' => 'word_reading']))
            ->assertOk()
            ->assertJsonFragment(['k' => 'Missed', 'v' => 'pig, hen']);
    }

    public function test_the_window_drops_the_grade_tag_on_classes_when_the_teacher_has_one_grade(): void
    {
        [$u, $t] = $this->teacher(['Grade 1']);
        SchoolClass::create(['teacher_id' => $t->id, 'name' => 'Gumamela', 'grade_level' => 'Grade 1', 'section' => 'Gumamela', 'school_year' => SchoolClass::currentSchoolYear()]);

        $html = $this->actingAs($u)->get(route('teacher.activities.index', ['generate' => 1]))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/data-g-class="\d+" data-grade="Grade 1"[^>]*>Gumamela<\/button>/', $html);
        $this->assertStringContainsString('From this class', $html);
    }
}
