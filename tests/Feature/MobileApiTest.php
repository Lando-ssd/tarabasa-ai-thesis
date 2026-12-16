<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\ActivityAssignment;
use App\Models\Learner;
use App\Models\PersonalWordBank;
use App\Models\ReadingSession;
use App\Models\SchoolClass;
use App\Models\Teacher;
use App\Models\User;
use App\Support\LearnerCode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * The phone app's Learner API (routes/api.php): sign in with a token, the Home numbers, what to read, the practice
 * tries, a real reading with its quiz, and the wake call. It must say the same things the website says, never send a
 * quiz answer to the phone, and keep practice and real readings apart.
 */
class MobileApiTest extends TestCase
{
    use RefreshDatabase;

    private int $seq = 0;

    private function teacher(): Teacher
    {
        $n = ++$this->seq;
        $user = User::create(['first_name' => 'Ana', 'last_name' => "Reyes{$n}", 'email' => "m{$n}@example.com", 'password' => 'Passw0rd!', 'user_type' => 'Teacher']);

        return Teacher::create(['user_id' => $user->id, 'school_name' => 'Rizal ES', 'employee_id' => "M{$n}", 'status' => 'Active']);
    }

    private function learner(array $o = []): Learner
    {
        $n = ++$this->seq;

        return Learner::create($o + [
            'learner_code' => LearnerCode::generate(), 'first_name' => "Kid{$n}", 'last_name' => 'Cruz', 'grade_level' => 'Grade 1',
            'pin' => '1234', 'avatar_id' => 'A', 'mastery_level' => 'Developing', 'reading_rung' => 3,
        ]);
    }

    private function activity(Teacher $t, array $o = []): Activity
    {
        return Activity::create($o + [
            'created_by_teacher_id' => $t->id, 'grade_level' => 'Grade 1', 'competency' => 'foundational_reading', 'competency_label' => 'Foundational Reading',
            'activity_type' => 'word_reading', 'difficulty_tier' => 'Easy', 'ai_difficulty_tier' => 'Easy', 'title' => 'Farm Words', 'instructions' => 'Read the words.',
            'passage_text' => 'cat dog pig hen cow bat rat fox', 'reference_text' => 'cat dog pig hen cow bat rat fox', 'word_count' => 8, 'status' => 'Approved',
        ]);
    }

    private function finishedCheck(Learner $kid, Activity $any): void
    {
        ReadingSession::create(['learner_id' => $kid->id, 'activity_id' => $any->id, 'session_type' => 'Diagnostic', 'initiated_by' => 'Teacher', 'accuracy_percent' => 80]);
    }

    /** @return array{0:Learner,1:Activity,2:Teacher} a child who finished the first check, with one activity given to the class */
    private function child(array $o = []): array
    {
        $teacher = $this->teacher();
        $class = SchoolClass::create(['teacher_id' => $teacher->id, 'name' => 'Rizal', 'grade_level' => 'Grade 1', 'section' => 'A', 'school_year' => SchoolClass::currentSchoolYear()]);
        $kid = $this->learner($o + ['class_id' => $class->id]);
        $activity = $this->activity($teacher);
        ActivityAssignment::create(['activity_id' => $activity->id, 'class_id' => $class->id, 'assigned_by_teacher_id' => $teacher->id]);
        $this->finishedCheck($kid, $activity);
        config(['services.reading_ai.url' => 'https://reading.test']);

        return [$kid, $activity, $teacher];
    }

    private function audio(): UploadedFile
    {
        return UploadedFile::fake()->create('recording.m4a', 40, 'audio/mp4');
    }

    /** A Reading-api /analyze answer for "cat dog pig hen cow bat rat fox". */
    private function analysis(float $accuracy = 100.0, array $wrong = []): array
    {
        $words = ['cat', 'dog', 'pig', 'hen', 'cow', 'bat', 'rat', 'fox'];
        $feedback = [];
        $stamps = [];
        foreach ($words as $i => $w) {
            $bad = $wrong[$i] ?? null;
            $feedback[] = $bad ? ['reference' => $w, 'spoken' => $bad[0], 'status' => 'substitution'] : ['reference' => $w, 'spoken' => $w, 'status' => 'correct'];
            $stamps[] = ['word' => $bad[0] ?? $w, 'start' => $i, 'end' => $i + .5, 'confidence' => $bad[1] ?? 1.0];
        }

        return [
            'accuracy' => ['accuracy_score' => $accuracy, 'spoken_word_count' => 8, 'word_feedback' => $feedback, 'substitutions' => count($wrong), 'deletions' => 0, 'insertions' => 0],
            'speed' => ['wcpm' => 60, 'speed_score' => 70],
            'prosody' => ['prosody_score' => 60],
            'word_timestamps' => $stamps,
        ];
    }

    // ------------------------------------------------------------- signing in

    public function test_a_child_signs_in_with_the_code_and_pin_and_gets_a_token_and_the_new_fields(): void
    {
        [$kid] = $this->child(['mastery_level' => 'Beginning', 'reading_rung' => 1]);

        $login = $this->postJson('/api/learner/login', ['learner_code' => strtolower($kid->learner_code), 'pin' => '1234'])->assertOk();

        $this->assertNotEmpty($login->json('token'));
        $this->assertFalse($login->json('needsDiagnostic'));
        $this->assertSame($kid->learner_code, $login->json('learner.learnerCode'));
        $this->assertSame(['step' => 2, 'name' => 'Word Builder'], $login->json('learner.readingStep'));
        $this->assertSame('blue', $login->json('learner.themeColor'));
        $this->assertSame(0, $login->json('learner.dayStreak'));
        // Never anything secret about the child in the payload.
        $this->assertArrayNotHasKey('pin', $login->json('learner'));

        // The token works on a protected call, and the call without it is a plain 401.
        $this->withToken($login->json('token'))->getJson('/api/learner/dashboard')->assertOk();
        $this->flushHeaders();
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/learner/dashboard')->assertUnauthorized();
    }

    public function test_a_wrong_pin_is_refused_with_one_plain_message_and_a_child_with_no_first_check_is_told_so(): void
    {
        $kid = $this->learner(['mastery_level' => null, 'reading_rung' => null]);

        // A wrong PIN and an unknown code get the very same message, so nobody can tell which one was wrong.
        $this->postJson('/api/learner/login', ['learner_code' => $kid->learner_code, 'pin' => '0000'])->assertUnprocessable()->assertJsonPath('errors.pin.0', 'Incorrect code or PIN.');
        $this->postJson('/api/learner/login', ['learner_code' => 'TB26-00000', 'pin' => '1234'])->assertUnprocessable()->assertJsonPath('errors.pin.0', 'Incorrect code or PIN.');

        $login = $this->postJson('/api/learner/login', ['learner_code' => $kid->learner_code, 'pin' => '1234'])->assertOk();
        $this->assertTrue($login->json('needsDiagnostic'));
        $this->assertNull($login->json('learner.readingStep.step'));
        $this->assertSame('New Reader', $login->json('learner.readingStep.name'));
    }

    public function test_logging_out_really_ends_the_token(): void
    {
        [$kid] = $this->child();
        $token = $this->postJson('/api/learner/login', ['learner_code' => $kid->learner_code, 'pin' => '1234'])->json('token');

        $this->withToken($token)->postJson('/api/learner/logout')->assertOk();

        $this->assertSame(0, $kid->tokens()->count());
    }

    // ------------------------------------------------------------- Home

    public function test_home_carries_the_reading_path_the_day_streak_the_weekly_goal_and_all_the_badges(): void
    {
        [$kid, $activity] = $this->child(['mastery_level' => 'Developing', 'reading_rung' => 3]);
        ReadingSession::create(['learner_id' => $kid->id, 'activity_id' => $activity->id, 'session_type' => 'Practice', 'initiated_by' => 'Teacher', 'accuracy_percent' => 90]);
        Sanctum::actingAs($kid, ['*']);

        $home = $this->getJson('/api/learner/dashboard')->assertOk();

        $path = $home->json('readingPath');
        $this->assertSame(['Letter Explorer', 'Word Builder', 'Sentence Reader', 'Story Reader'], array_column($path, 'name'));
        $this->assertSame([false, false, true, false], array_column($path, 'isCurrent'), 'the child is marked on their own step');
        $this->assertSame(1, $home->json('streak.days'));
        $this->assertCount(7, $home->json('streak.week'));
        $this->assertSame(['done' => 1, 'target' => 5, 'met' => false], $home->json('weeklyGoal'));
        $this->assertCount(7, $home->json('growth.days'));
        $this->assertGreaterThanOrEqual(100, count($home->json('badges')), 'all the badges are listed, earned or not');
    }

    public function test_home_says_how_many_great_readings_the_child_has_toward_growing(): void
    {
        [$kid, $activity, $teacher] = $this->child(['mastery_level' => 'Developing', 'reading_rung' => 3]);
        Sanctum::actingAs($kid, ['*']);

        $fresh = $this->getJson('/api/learner/dashboard')->assertOk()->json('pathProgress');
        $this->assertSame(0, $fresh['have']);
        $this->assertSame((int) config('progression.up_readings'), $fresh['need']);
        $this->assertFalse($fresh['atTop']);

        // One strong reading of a long enough text counts; the sessions are never changed by looking.
        $long = $this->activity($teacher, ['title' => 'A longer one', 'word_count' => 40]);
        ReadingSession::create(['learner_id' => $kid->id, 'activity_id' => $long->id, 'session_type' => 'Practice', 'initiated_by' => 'Teacher', 'accuracy_percent' => 96]);
        $before = ReadingSession::count();

        $after = $this->getJson('/api/learner/dashboard')->assertOk()->json('pathProgress');
        $this->assertSame(1, $after['have']);
        $this->assertSame($before, ReadingSession::count());
    }

    public function test_a_child_on_the_top_rung_is_marked_as_at_the_top(): void
    {
        [$kid] = $this->child(['mastery_level' => 'Proficient', 'reading_rung' => (int) config('progression.top_rung')]);
        Sanctum::actingAs($kid, ['*']);

        $this->assertTrue($this->getJson('/api/learner/dashboard')->assertOk()->json('pathProgress.atTop'));
    }

    public function test_every_badge_comes_with_a_group_name_an_icon_the_phone_can_draw_and_no_rule(): void
    {
        [$kid] = $this->child();
        Sanctum::actingAs($kid, ['*']);

        $badges = $this->getJson('/api/learner/dashboard')->assertOk()->json('badges');

        $sprite = \Illuminate\Support\Facades\File::get(public_path('icons/badges.svg'));
        foreach ($badges as $badge) {
            $this->assertNotEmpty($badge['category'], $badge['code'].' has a group name');
            $this->assertStringContainsString('id="ph-'.$badge['icon'].'"', $sprite, $badge['code'].' uses an icon that exists');
            $this->assertArrayNotHasKey('rule', $badge, 'how a badge is earned stays on the server');
        }
        $this->assertContains('Reading', array_column($badges, 'category'));
    }

    public function test_home_is_not_available_before_the_first_check_and_says_why(): void
    {
        $kid = $this->learner(['mastery_level' => null, 'reading_rung' => null]);
        Sanctum::actingAs($kid, ['*']);

        $this->getJson('/api/learner/dashboard')->assertForbidden()->assertJsonPath('error', 'diagnostic_required');
    }

    public function test_the_website_home_and_the_phone_home_share_one_set_of_numbers(): void
    {
        [$kid, $activity] = $this->child();
        ReadingSession::create(['learner_id' => $kid->id, 'activity_id' => $activity->id, 'session_type' => 'Practice', 'initiated_by' => 'Teacher', 'accuracy_percent' => 90]);

        $shared = \App\Support\LearnerHome::for($kid);
        Sanctum::actingAs($kid, ['*']);
        $home = $this->getJson('/api/learner/dashboard')->json();

        $this->assertSame($shared['dayStreak'], $home['streak']['days']);
        $this->assertSame($shared['weeklyCount'], $home['weeklyGoal']['done']);
        $this->actingAs($kid, 'learner')->get(route('learner.dashboard'))->assertOk();
    }

    // ------------------------------------------------------------- what to read

    public function test_the_activity_list_and_detail_never_send_a_quiz_answer_to_the_phone(): void
    {
        [$kid, , $teacher] = $this->child();
        $quiz = $this->activity($teacher, [
            'title' => 'Coral Reef', 'competency' => 'reading_comprehension', 'competency_label' => 'Reading Comprehension', 'activity_type' => 'comprehension',
            'follow_up_questions' => [
                ['question' => 'What lived in the reef?', 'choices' => ['A green turtle', 'A red bus', 'A blue shoe'], 'answer' => 'A green turtle', 'explanation' => 'It says the turtle lived there.'],
                ['question' => 'Where was it?', 'choices' => ['In the sea', 'On the moon'], 'answer' => 'In the sea', 'explanation' => 'The reef is in the sea.'],
            ],
        ]);
        ActivityAssignment::create(['activity_id' => $quiz->id, 'class_id' => $kid->class_id, 'assigned_by_teacher_id' => $teacher->id]);
        Sanctum::actingAs($kid, ['*']);

        $list = $this->getJson('/api/learner/activities')->assertOk();
        $this->assertCount(2, $list->json('options'));

        $detail = $this->getJson("/api/learner/activities/{$quiz->id}")->assertOk();
        $this->assertSame('Read the words.', $detail->json('instructions'));
        $this->assertSame([
            ['question' => 'What lived in the reef?', 'choices' => ['A green turtle', 'A red bus', 'A blue shoe']],
            ['question' => 'Where was it?', 'choices' => ['In the sea', 'On the moon']],
        ], $detail->json('quizQuestions'));
        $body = $detail->getContent();
        $this->assertStringNotContainsString('explanation', $body);
        $this->assertStringNotContainsString('"answer"', $body);
        $this->assertStringNotContainsString('It says the turtle lived there.', $body);
        $this->assertSame(['triesLeft' => 2, 'startAt' => 'listen'], $detail->json('practice'));
    }

    public function test_an_activity_with_no_quiz_has_an_empty_quiz_and_a_child_cannot_open_somebody_elses(): void
    {
        [$kid, $activity] = $this->child();
        $other = $this->activity($this->teacher(), ['title' => 'Somebody else']);
        Sanctum::actingAs($kid, ['*']);

        $this->getJson("/api/learner/activities/{$activity->id}")->assertOk()->assertJsonPath('quizQuestions', []);
        $this->getJson("/api/learner/activities/{$other->id}")->assertForbidden();
    }

    public function test_a_finished_activity_starts_at_reading_for_real(): void
    {
        [$kid, $activity] = $this->child();
        ReadingSession::create(['learner_id' => $kid->id, 'activity_id' => $activity->id, 'session_type' => 'Practice', 'initiated_by' => 'Teacher', 'accuracy_percent' => 80]);
        Sanctum::actingAs($kid, ['*']);

        $this->getJson("/api/learner/activities/{$activity->id}")->assertJsonPath('practice.startAt', 'real');
        $this->getJson("/api/learner/activities/{$activity->id}?stage=listen")->assertJsonPath('practice.startAt', 'listen');
    }

    // ------------------------------------------------------------- the two free practice tries

    public function test_a_practice_try_counts_for_nothing_and_there_are_two_of_them(): void
    {
        [$kid, $activity] = $this->child(['points' => 10, 'streak' => 2]);
        Sanctum::actingAs($kid, ['*']);
        Http::fake(['reading.test/analyze' => Http::response($this->analysis(75.0, [3 => ['hand', 0.3], 5 => ['bad', 0.95]]))]);

        $first = $this->post("/api/learner/activities/{$activity->id}/practice", ['audio' => $this->audio()], ['Accept' => 'application/json'])->assertOk();
        $this->assertSame('scored', $first->json('status'));
        $this->assertSame(1, $first->json('triesLeft'));
        $this->assertNotEmpty($first->json('wordBreakdown'));
        $this->assertNotNull($first->json('wordCounts'), 'the "N of M words read right" numbers come with the feedback');

        // Nothing moved and nothing was saved.
        $kid->refresh();
        $this->assertSame([10, 2, 'Developing'], [$kid->points, $kid->streak, $kid->mastery_level]);
        $this->assertSame(0, ReadingSession::where('learner_id', $kid->id)->where('session_type', 'Practice')->count());
        $this->assertSame(0, PersonalWordBank::count());

        $this->post("/api/learner/activities/{$activity->id}/practice", ['audio' => $this->audio()], ['Accept' => 'application/json'])->assertOk()->assertJsonPath('triesLeft', 0);

        // Both tries used: nothing is sent to the scoring service any more.
        Http::fake();
        $this->post("/api/learner/activities/{$activity->id}/practice", ['audio' => $this->audio()], ['Accept' => 'application/json'])
            ->assertOk()->assertJsonPath('status', 'no_tries_left');
        Http::assertNothingSent();
        $this->getJson("/api/learner/activities/{$activity->id}?stage=try")->assertJsonPath('practice.startAt', 'real');
    }

    public function test_a_practice_try_that_could_not_be_heard_does_not_use_up_a_try(): void
    {
        [$kid, $activity] = $this->child();
        Sanctum::actingAs($kid, ['*']);
        Http::fake(['reading.test/analyze' => Http::response(['detail' => 'Audio is silent or nearly silent.'], 422)]);

        $this->post("/api/learner/activities/{$activity->id}/practice", ['audio' => $this->audio()], ['Accept' => 'application/json'])
            ->assertOk()->assertJsonPath('status', 'unclear')->assertJsonPath('triesLeft', 2);
    }

    public function test_practice_needs_a_recording_and_an_activity_the_child_may_open(): void
    {
        [$kid, $activity] = $this->child();
        $other = $this->activity($this->teacher(), ['title' => 'Somebody else']);
        Sanctum::actingAs($kid, ['*']);

        $this->postJson("/api/learner/activities/{$other->id}/practice")->assertForbidden();
        $this->postJson("/api/learner/activities/{$activity->id}/practice")->assertUnprocessable();
    }

    // ------------------------------------------------------------- a real reading

    public function test_a_real_reading_is_scored_saved_and_returns_what_the_results_need(): void
    {
        [$kid, $activity] = $this->child(['points' => 0]);
        Sanctum::actingAs($kid, ['*']);
        Http::fake(['reading.test/analyze' => Http::response($this->analysis(75.0, [3 => ['hand', 0.3], 5 => ['bad', 0.95]]))]);

        $result = $this->post("/api/learner/activities/{$activity->id}/record", ['audio' => $this->audio()], ['Accept' => 'application/json'])->assertOk();

        $this->assertSame('scored', $result->json('status'));
        $this->assertSame($activity->id, $result->json('activityId'));
        $this->assertGreaterThan(0, $result->json('pointsEarned'));
        $this->assertNotEmpty($result->json('wordBreakdown'));
        $this->assertSame(1, $result->json('learner.dayStreak'), 'the reading counts toward the day streak right away');
        $this->assertNotNull($result->json('progress'));
        $this->assertSame(1, ReadingSession::where('learner_id', $kid->id)->where('session_type', 'Practice')->count());
    }

    public function test_the_comprehension_quiz_is_marked_on_the_server_from_the_picked_choice_text(): void
    {
        [$kid, , $teacher] = $this->child();
        $quiz = $this->activity($teacher, [
            'title' => 'Coral Reef', 'competency' => 'reading_comprehension', 'competency_label' => 'Reading Comprehension', 'activity_type' => 'comprehension',
            'follow_up_questions' => [
                ['question' => 'What lived in the reef?', 'choices' => ['A green turtle', 'A red bus'], 'answer' => 'A green turtle', 'explanation' => 'x'],
                ['question' => 'Where was it?', 'choices' => ['In the sea', 'On the moon'], 'answer' => 'In the sea', 'explanation' => 'y'],
            ],
        ]);
        ActivityAssignment::create(['activity_id' => $quiz->id, 'class_id' => $kid->class_id, 'assigned_by_teacher_id' => $teacher->id]);
        Sanctum::actingAs($kid, ['*']);
        Http::fake(['reading.test/analyze' => Http::response($this->analysis(100.0))]);

        $result = $this->post("/api/learner/activities/{$quiz->id}/record", ['audio' => $this->audio(), 'answers' => ['A green turtle', 'On the moon']], ['Accept' => 'application/json'])->assertOk();

        $this->assertSame(1, $result->json('comprehension.correctCount'));
        $this->assertSame(2, $result->json('comprehension.totalCount'));
        $this->assertEqualsWithDelta(50.0, (float) ReadingSession::where('learner_id', $kid->id)->latest('id')->value('comprehension_score'), 0.01);
    }

    public function test_a_reading_that_could_not_be_heard_saves_nothing(): void
    {
        [$kid, $activity] = $this->child();
        Sanctum::actingAs($kid, ['*']);
        Http::fake(['reading.test/analyze' => Http::response(['detail' => 'Audio is silent or nearly silent.'], 422)]);

        $this->post("/api/learner/activities/{$activity->id}/record", ['audio' => $this->audio()], ['Accept' => 'application/json'])
            ->assertOk()->assertJsonPath('status', 'unclear')->assertJsonPath('final', false);
        $this->assertSame(0, ReadingSession::where('learner_id', $kid->id)->where('session_type', 'Practice')->count());
    }

    // ------------------------------------------------------------- the small ones

    public function test_the_text_size_choice_is_saved_and_must_be_one_to_five(): void
    {
        [$kid] = $this->child();
        Sanctum::actingAs($kid, ['*']);

        $this->postJson('/api/learner/reading-preferences/font-step', ['step' => 5])->assertOk();
        $this->assertSame(5, $kid->fresh()->reading_font_step);
        $this->postJson('/api/learner/reading-preferences/font-step', ['step' => 6])->assertUnprocessable();
    }

    public function test_the_wake_call_answers_at_once_and_needs_a_token(): void
    {
        [$kid] = $this->child();
        config(['services.reading_ai.url' => 'https://reading.test']);
        Http::fake();

        $this->getJson('/api/learner/warm')->assertUnauthorized();

        Sanctum::actingAs($kid, ['*']);
        $this->getJson('/api/learner/warm')->assertNoContent();
    }

    // ------------------------------------------------------------- My Shelf

    public function test_the_shelf_lists_the_stories_a_child_really_read_with_how_many_times_and_never_a_percentage(): void
    {
        [$kid, $read] = $this->child();
        $neverRead = $this->activity($this->teacher(), ['title' => 'Not yet']);
        ReadingSession::create(['learner_id' => $kid->id, 'activity_id' => $read->id, 'session_type' => 'Practice', 'initiated_by' => 'Teacher', 'accuracy_percent' => 70, 'timestamp' => now()->subDays(2)]);
        ReadingSession::create(['learner_id' => $kid->id, 'activity_id' => $read->id, 'session_type' => 'Practice', 'initiated_by' => 'Teacher', 'accuracy_percent' => 92, 'timestamp' => now()->subDay()]);
        Sanctum::actingAs($kid, ['*']);

        $shelf = $this->getJson('/api/learner/bookshelf')->assertOk();

        $this->assertCount(1, $shelf->json('books'), 'a story the child never read is not on the shelf, and the first check is not a book');
        $book = $shelf->json('books.0');
        $this->assertSame($read->id, $book['id']);
        $this->assertSame(2, $book['timesRead']);
        $this->assertNotEmpty($book['lastRead']);
        $this->assertSame(['id', 'title', 'wordCount', 'timesRead', 'lastRead', 'picture', 'photo'], array_keys($book), 'no accuracy and no score for a child to see');
        $this->assertNull($book['photo'], 'photo is only the address of a teacher\'s own picture, and this story has none');
        $this->assertNotContains($neverRead->id, array_column($shelf->json('books'), 'id'));
    }

    public function test_only_a_story_the_child_really_read_can_be_opened_or_re_read(): void
    {
        [$kid, $read] = $this->child();
        $other = $this->activity($this->teacher(), ['title' => 'Somebody else']);
        ReadingSession::create(['learner_id' => $kid->id, 'activity_id' => $read->id, 'session_type' => 'Practice', 'initiated_by' => 'Teacher', 'accuracy_percent' => 80]);
        Sanctum::actingAs($kid, ['*']);

        $this->getJson("/api/learner/bookshelf/{$read->id}")->assertOk()->assertJsonPath('title', $read->title)->assertJsonPath('passageText', $read->passage_text);
        $this->getJson("/api/learner/bookshelf/{$other->id}")->assertForbidden();
        $this->postJson("/api/learner/bookshelf/{$other->id}/reread")->assertForbidden();
        $this->postJson("/api/learner/bookshelf/{$read->id}/reread")->assertUnprocessable();
    }

    public function test_a_free_re_read_gives_feedback_and_changes_nothing(): void
    {
        [$kid, $read] = $this->child(['points' => 40, 'streak' => 3]);
        ReadingSession::create(['learner_id' => $kid->id, 'activity_id' => $read->id, 'session_type' => 'Practice', 'initiated_by' => 'Teacher', 'accuracy_percent' => 80]);
        Sanctum::actingAs($kid, ['*']);
        Http::fake(['reading.test/analyze' => Http::response($this->analysis(75.0, [3 => ['hand', 0.3], 5 => ['bad', 0.95]]))]);
        $before = [$kid->fresh()->points, $kid->fresh()->streak, $kid->fresh()->mastery_level, ReadingSession::count(), PersonalWordBank::count()];

        $result = $this->post("/api/learner/bookshelf/{$read->id}/reread", ['audio' => $this->audio()], ['Accept' => 'application/json'])->assertOk();

        $this->assertSame('scored', $result->json('status'));
        $this->assertNotEmpty($result->json('wordBreakdown'));
        $this->assertNotNull($result->json('wordCounts'));
        $after = [$kid->fresh()->points, $kid->fresh()->streak, $kid->fresh()->mastery_level, ReadingSession::count(), PersonalWordBank::count()];
        $this->assertSame($before, $after, 'points, streak, level, readings and the word bank are all untouched');
    }

    public function test_a_re_read_that_could_not_be_heard_just_says_try_again_with_no_limit(): void
    {
        [$kid, $read] = $this->child();
        ReadingSession::create(['learner_id' => $kid->id, 'activity_id' => $read->id, 'session_type' => 'Practice', 'initiated_by' => 'Teacher', 'accuracy_percent' => 80]);
        Sanctum::actingAs($kid, ['*']);
        Http::fake(['reading.test/analyze' => Http::response(['detail' => 'Audio is silent or nearly silent.'], 422)]);

        foreach (range(1, 4) as $try) {
            $this->post("/api/learner/bookshelf/{$read->id}/reread", ['audio' => $this->audio()], ['Accept' => 'application/json'])
                ->assertOk()->assertExactJson(['status' => 'unclear']);
        }
    }

    // ------------------------------------------------------------- Practice Games

    private function oneWord(string $word, string $status, ?string $spoken = null): array
    {
        return [
            'accuracy' => [
                'accuracy_score' => $status === 'correct' ? 100 : 0, 'spoken_word_count' => 1, 'substitutions' => 0, 'deletions' => 0, 'insertions' => 0,
                'word_feedback' => [['reference' => $word, 'spoken' => $spoken ?? $word, 'status' => $status]],
            ],
            'speed' => ['wcpm' => 40], 'prosody' => ['prosody_score' => 50],
            'word_timestamps' => [['word' => $spoken ?? $word, 'start' => 0, 'end' => 0.5, 'confidence' => 0.9]],
        ];
    }

    /** A Reading-api /analyze answer for several words: each pair is [reference, status] or [reference, status, spoken]. */
    private function manyWords(array $pairs): array
    {
        $feedback = [];
        $stamps = [];
        foreach ($pairs as $i => $p) {
            $feedback[] = ['reference' => $p[0], 'spoken' => $p[2] ?? $p[0], 'status' => $p[1]];
            $stamps[] = ['word' => $p[2] ?? $p[0], 'start' => $i, 'end' => $i + .5, 'confidence' => 0.9];
        }

        return [
            'accuracy' => ['accuracy_score' => 0, 'spoken_word_count' => count($pairs), 'substitutions' => 0, 'deletions' => 0, 'insertions' => 0, 'word_feedback' => $feedback],
            'speed' => ['wcpm' => 40], 'prosody' => ['prosody_score' => 50],
            'word_timestamps' => $stamps,
        ];
    }

    public function test_the_games_start_a_child_at_a_level_from_their_reading_step_and_recommend_a_real_game(): void
    {
        // Every game is a read-aloud game, so the level a game starts at follows where the child is on the reading path
        // (the step from the first check), not their grade. The default test child is on step 3 (longer sentences).
        [$kid] = $this->child(['reading_rung' => 3]);
        Sanctum::actingAs($kid, ['*']);
        $games = $this->getJson('/api/learner/games')->assertOk();
        $this->assertSame(2, $games->json('startLevel'));
        $this->assertSame('sentence-stars', $games->json('recommended'));
        $this->assertSame('sentences', $games->json('reason'));

        foreach ([[0, 1, 'word-train', 'letters'], [1, 1, 'word-train', 'first-words'], [2, 2, 'sentence-stars', 'sentences'], [5, 3, 'sentence-stars', 'sentences']] as [$rung, $level, $game, $reason]) {
            [$kid] = $this->child(['reading_rung' => $rung]);
            Sanctum::actingAs($kid, ['*']);
            $games = $this->getJson('/api/learner/games')->assertOk();
            $this->assertSame([$level, $game, $reason], [$games->json('startLevel'), $games->json('recommended'), $games->json('reason')], "step {$rung}");
        }

        // A child with words they keep missing is led to the game that drills those very words.
        [$kid] = $this->child(['reading_rung' => 3]);
        PersonalWordBank::create(['learner_id' => $kid->id, 'word' => 'hen', 'mastery_status' => 'Struggling']);
        Sanctum::actingAs($kid, ['*']);
        $games = $this->getJson('/api/learner/games')->assertOk();
        $this->assertSame(['balloon-pop', 'own-words'], [$games->json('recommended'), $games->json('reason')]);

        // The old keys of the spelling and matching games are gone from this answer.
        $this->assertArrayNotHasKey('letterLevels', $games->json());
        $this->assertArrayNotHasKey('hasCompetencyData', $games->json());
    }

    public function test_only_a_build_that_asks_is_told_to_lead_with_sound_hunt(): void
    {
        // A child on the Letters step: an older phone build (it never sends sounds=1) keeps the answer it always had.
        [$kid] = $this->child(['reading_rung' => 0]);
        Sanctum::actingAs($kid, ['*']);
        $old = $this->getJson('/api/learner/games?syllables=1')->assertOk();
        $this->assertSame(['word-train', 'letters'], [$old->json('recommended'), $old->json('reason')]);

        $new = $this->getJson('/api/learner/games?syllables=1&sounds=1')->assertOk();
        $this->assertSame(['sound-hunt', 'sounds'], [$new->json('recommended'), $new->json('reason')]);
        $this->assertTrue($new->json('goodForYou'));

        // The first words step is "good for you" but keeps its own recommendation; above it nothing is said.
        foreach ([[1, true, 'word-train'], [4, false, 'sentence-stars']] as [$rung, $good, $game]) {
            [$kid] = $this->child(['reading_rung' => $rung]);
            Sanctum::actingAs($kid, ['*']);
            $answer = $this->getJson('/api/learner/games?sounds=1')->assertOk();
            $this->assertSame([$good, $game], [$answer->json('goodForYou'), $answer->json('recommended')], "step {$rung}");
        }
    }

    public function test_sound_hunt_sends_its_questions_the_start_level_and_whether_the_cards_show_words(): void
    {
        [$kid] = $this->child(['reading_rung' => 0]);
        Sanctum::actingAs($kid, ['*']);

        $sounds = $this->getJson('/api/learner/games/sounds')->assertOk();
        $this->assertSame([1, false], [$sounds->json('startLevel'), $sounds->json('readsWords')]);
        $this->assertSame(['1' => 'Rhymes', '2' => 'First sounds', '3' => 'Last sounds'], $sounds->json('levelNames'));
        $this->assertSame([], $sounds->json('clips'), 'no voice clips are shipped until they have been made');

        $this->assertSame(['1', '2', '3'], array_map('strval', array_keys($sounds->json('levels'))));
        foreach ($sounds->json('levels') as $level => $questions) {
            $this->assertCount((int) config('sound_hunt.pool'), $questions, "level {$level}");
            foreach ($questions as $q) {
                $this->assertSame(['kind', 'target', 'answer', 'choices', 'mark', 'say', 'screen'], array_keys($q));
                $this->assertContains($q['answer'], $q['choices']);
                $this->assertSame(['ask', 'again', 'right', 'reveal'], array_keys($q['say']));
                $this->assertSame(['parts', 'text'], array_keys($q['say']['ask']));
            }
        }

        // A child who reads sees the words, and starts one level higher.
        [$kid] = $this->child(['reading_rung' => 1]);
        Sanctum::actingAs($kid, ['*']);
        $sounds = $this->getJson('/api/learner/games/sounds')->assertOk();
        $this->assertSame([2, true], [$sounds->json('startLevel'), $sounds->json('readsWords')]);
    }

    public function test_sound_hunt_lists_the_clips_that_exist_and_a_finished_game_is_reported(): void
    {
        $dir = 'audio/sound-hunt-test-'.uniqid();
        config(['sound_hunt.clips.directory' => $dir]);
        \Illuminate\Support\Facades\File::ensureDirectoryExists(public_path($dir));
        try {
            \Illuminate\Support\Facades\File::put(public_path("$dir/w-cat.mp3"), 'x');
            [$kid] = $this->child(['reading_rung' => 2]);
            Sanctum::actingAs($kid, ['*']);

            $clips = $this->getJson('/api/learner/games/sounds')->assertOk()->json('clips');
            $this->assertSame(['w-cat'], array_keys($clips));
            $this->assertStringEndsWith("$dir/w-cat.mp3", $clips['w-cat']);
        } finally {
            \Illuminate\Support\Facades\File::deleteDirectory(public_path($dir));
        }

        $this->postJson('/api/learner/games/sound-hunt/finish', ['level_reached' => 3, 'top_level_cleared' => true, 'had_perfect_round' => true, 'rounds' => 1])
            ->assertOk()->assertJsonStructure(['newBadges']);
        $this->assertSame(1, \App\Models\GamePlay::where('learner_id', $kid->id)->where('game', 'sound-hunt')->count());
    }

    public function test_the_word_levels_come_with_the_childs_own_missed_words_first_by_length(): void
    {
        [$kid] = $this->child();
        PersonalWordBank::create(['learner_id' => $kid->id, 'word' => 'hen', 'mastery_status' => 'Struggling']);
        PersonalWordBank::create(['learner_id' => $kid->id, 'word' => 'castle', 'mastery_status' => 'Struggling']);
        Sanctum::actingAs($kid, ['*']);

        $words = $this->getJson('/api/learner/games/words')->assertOk();

        $this->assertSame(2, $words->json('startLevel'));
        $this->assertContains('hen', $words->json('levels.1.struggling'));
        $this->assertContains('castle', $words->json('levels.3.struggling'));
        $this->assertNotContains('castle', $words->json('levels.1.struggling'), 'a word goes to the level of its length');
        $this->assertContains('cat', $words->json('levels.1.fallback'));
        $this->assertContains('frog', $words->json('levels.2.fallback'));
    }

    public function test_word_train_offers_rows_of_words_or_for_a_child_on_the_letters_step_rows_of_letters(): void
    {
        [$kid] = $this->child(['reading_rung' => 3]);
        PersonalWordBank::create(['learner_id' => $kid->id, 'word' => 'hen', 'mastery_status' => 'Struggling']);
        Sanctum::actingAs($kid, ['*']);
        $train = $this->getJson('/api/learner/games/train')->assertOk();
        $this->assertSame('words', $train->json('mode'));
        $this->assertSame([3, 4, 5], array_values(array_map('intval', $train->json('cars'))), 'more cars at each level');
        $this->assertContains('hen', $train->json('levels.1.struggling'), "the child's own missed word comes first");

        [$kid] = $this->child(['reading_rung' => 0]);
        Sanctum::actingAs($kid, ['*']);
        $train = $this->getJson('/api/learner/games/train')->assertOk();
        $this->assertSame('letters', $train->json('mode'));
        $this->assertSame([4, 5, 6], array_values(array_map('intval', $train->json('cars'))));
        $this->assertCount(6, $train->json('levels.1.fallback'), 'level 1 is the first set of six letters');
        $this->assertCount(18, $train->json('levels.3.fallback'), 'each level adds a set');
        $this->assertSame(['s', 'a', 't', 'p', 'i', 'n'], $train->json('levels.1.fallback'));
    }

    public function test_sentence_stars_offers_the_levels_sentences_and_puts_the_ones_with_the_childs_missed_words_first(): void
    {
        [$kid] = $this->child();
        PersonalWordBank::create(['learner_id' => $kid->id, 'word' => 'frog', 'mastery_status' => 'Struggling']);
        Sanctum::actingAs($kid, ['*']);

        $s = $this->getJson('/api/learner/games/sentences')->assertOk();

        $this->assertSame(2, $s->json('startLevel'));
        $this->assertContains('The cat sat.', $s->json('levels.1.fallback'));
        $this->assertContains('The frog sat on a log.', $s->json('levels.2.preferred'), 'a sentence with a word the child misses is preferred');
        $this->assertNotContains('We swim in the pond.', $s->json('levels.2.preferred'));
        $this->assertContains('We swim in the pond.', $s->json('levels.2.fallback'), 'the whole level is still offered');
        $this->assertSame([], $s->json('levels.1.preferred'), 'nothing at level 1 matches, so nothing is singled out');
    }

    public function test_a_finished_game_is_recorded_once_and_may_earn_a_badge_and_nothing_else_moves(): void
    {
        [$kid] = $this->child(['points' => 30, 'streak' => 2]);
        Sanctum::actingAs($kid, ['*']);

        $done = $this->postJson('/api/learner/games/sentence-stars/finish', ['level_reached' => 2, 'top_level_cleared' => false, 'had_perfect_round' => true, 'rounds' => 3])
            ->assertOk()->assertJsonStructure(['newBadges']);

        $this->assertSame(1, \App\Models\GamePlay::where('learner_id', $kid->id)->where('game', 'sentence-stars')->count());
        $kid->refresh();
        $this->assertSame([30, 2, 'Developing'], [$kid->points, $kid->streak, $kid->mastery_level], 'games never move points, streak or level');
        foreach ($done->json('newBadges') as $badge) {
            $this->assertSame(['code', 'name', 'icon'], array_keys($badge));
        }
        $this->assertContains('game_letter_match_rookie', collect($done->json('newBadges'))->pluck('code')->all(), 'the first Sentence Stars game earns its Rookie badge');

        $this->postJson('/api/learner/games/no-such-game/finish', ['level_reached' => 1, 'top_level_cleared' => false, 'had_perfect_round' => false, 'rounds' => 1])->assertNotFound();
        $this->postJson('/api/learner/games/word-train/finish', ['level_reached' => 9, 'top_level_cleared' => false, 'had_perfect_round' => false, 'rounds' => 1])->assertUnprocessable();
        // The two retired games can no longer be reported.
        $this->postJson('/api/learner/games/word-builder/finish', ['level_reached' => 1, 'top_level_cleared' => false, 'had_perfect_round' => false, 'rounds' => 1])->assertNotFound();
        $this->postJson('/api/learner/games/letter-match/finish', ['level_reached' => 1, 'top_level_cleared' => false, 'had_perfect_round' => false, 'rounds' => 1])->assertNotFound();
    }

    public function test_a_row_or_a_sentence_read_aloud_is_heard_or_again_with_the_words_that_were_heard(): void
    {
        [$kid] = $this->child();
        Sanctum::actingAs($kid, ['*']);
        Http::fake(['reading.test/analyze' => Http::sequence()
            ->push($this->manyWords([['cat', 'correct'], ['dog', 'correct'], ['pig', 'correct']]))                       // all three
            ->push($this->manyWords([['cat', 'correct'], ['dog', 'substitution', 'dig'], ['pig', 'correct']]))            // two of three: enough
            ->push($this->manyWords([['cat', 'correct'], ['dog', 'deletion'], ['pig', 'substitution', 'big']]))            // one of three: not enough
            ->push($this->manyWords([['the', 'correct'], ['cat', 'correct'], ['sat', 'correct']]))]);

        $ask = fn (string $text, string $kind) => $this->post('/api/learner/games/check-text', ['text' => $text, 'kind' => $kind, 'audio' => $this->audio()], ['Accept' => 'application/json']);

        $ask('cat dog pig', 'row')->assertOk()->assertExactJson(['status' => 'heard', 'matched' => [true, true, true]]);
        $ask('cat dog pig', 'row')->assertOk()->assertExactJson(['status' => 'heard', 'matched' => [true, false, true]]);
        $ask('cat dog pig', 'row')->assertOk()->assertExactJson(['status' => 'again', 'matched' => [true, false, false]]);
        $ask('the cat sat', 'sentence')->assertOk()->assertJsonPath('status', 'heard');

        // What the checker is asked to listen for matches what was asked, whatever kind it is.
        Http::assertSent(fn ($request) => str_contains($request->url(), '/analyze') && str_contains($request->body(), 'cat dog pig'));
        Http::assertSent(fn ($request) => str_contains($request->body(), 'sentence_reading'));
    }

    public function test_a_game_never_calls_the_childs_reading_wrong_and_keeps_nothing(): void
    {
        [$kid] = $this->child();
        Sanctum::actingAs($kid, ['*']);
        Http::fake(['reading.test/analyze' => Http::sequence()->push(['detail' => 'Audio is silent or nearly silent.'], 422)]);
        $sessions = ReadingSession::count();
        $bank = PersonalWordBank::count();

        $this->post('/api/learner/games/check-text', ['text' => 's a t p', 'kind' => 'letters', 'audio' => $this->audio()], ['Accept' => 'application/json'])
            ->assertOk()->assertExactJson(['status' => 'again', 'matched' => [false, false, false, false]]);

        config(['services.reading_ai.url' => null]);
        $this->post('/api/learner/games/check-text', ['text' => 'cat dog pig', 'kind' => 'row', 'audio' => $this->audio()], ['Accept' => 'application/json'])
            ->assertOk()->assertJsonPath('status', 'unavailable');

        $this->assertSame([$sessions, $bank], [ReadingSession::count(), PersonalWordBank::count()], 'nothing a child reads in a game is kept');

        // Only plain lowercase words, a known kind, and not too many words.
        $this->postJson('/api/learner/games/check-text', ['text' => 'Cat Dog', 'kind' => 'row'])->assertUnprocessable();
        $this->postJson('/api/learner/games/check-text', ['text' => 'cat dog', 'kind' => 'spelling'])->assertUnprocessable();
        $this->post('/api/learner/games/check-text', ['text' => implode(' ', array_fill(0, 15, 'cat')), 'kind' => 'sentence', 'audio' => $this->audio()], ['Accept' => 'application/json'])->assertUnprocessable();
    }

    public function test_a_spoken_word_is_heard_or_again_never_wrong_and_nothing_is_saved(): void
    {
        [$kid] = $this->child();
        Sanctum::actingAs($kid, ['*']);
        // One answer per call, in order: said right, said as another word, and silence.
        Http::fake(['reading.test/analyze' => Http::sequence()
            ->push($this->oneWord('dog', 'correct'))
            ->push($this->oneWord('dog', 'substitution', 'dig'))
            ->push(['detail' => 'Audio is silent or nearly silent.'], 422)]);
        $sessions = ReadingSession::count();

        $this->post('/api/learner/games/check-word', ['word' => 'dog', 'audio' => $this->audio()], ['Accept' => 'application/json'])->assertOk()->assertExactJson(['status' => 'heard']);
        $this->post('/api/learner/games/check-word', ['word' => 'dog', 'audio' => $this->audio()], ['Accept' => 'application/json'])->assertOk()->assertExactJson(['status' => 'again']);
        $this->post('/api/learner/games/check-word', ['word' => 'dog', 'audio' => $this->audio()], ['Accept' => 'application/json'])->assertExactJson(['status' => 'again']);

        config(['services.reading_ai.url' => null]);
        $this->post('/api/learner/games/check-word', ['word' => 'dog', 'audio' => $this->audio()], ['Accept' => 'application/json'])->assertExactJson(['status' => 'unavailable']);

        $this->assertSame($sessions, ReadingSession::count(), 'nothing a child says in a game is kept');
        $this->postJson('/api/learner/games/check-word', ['word' => 'DOG'])->assertUnprocessable();
    }

    public function test_the_games_are_behind_the_first_check_and_a_sign_in(): void
    {
        $kid = $this->learner(['mastery_level' => null, 'reading_rung' => null]);

        $this->getJson('/api/learner/games')->assertUnauthorized();
        Sanctum::actingAs($kid, ['*']);
        $this->getJson('/api/learner/games')->assertForbidden()->assertJsonPath('error', 'diagnostic_required');
    }
}
