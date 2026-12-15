<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\ActivityAssignment;
use App\Models\Learner;
use App\Models\ReadingSession;
use App\Models\SchoolClass;
use App\Models\Teacher;
use App\Models\User;
use App\Services\DiagnosticBank;
use App\Support\LearnerCode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * The phone app gets the same pictures as the website: the story's one picture (not once the child is on the counted reading),
 * the pictures of single words after reading, the covers of the story books and the sticker on a finished book. The phone
 * draws them from an API address, which answers without a sign in because the same files are public on the website.
 */
class PhonePictureApiTest extends TestCase
{
    use RefreshDatabase;

    private Learner $kid;

    private Teacher $teacher;

    private SchoolClass $class;

    protected function setUp(): void
    {
        parent::setUp();

        $user = User::create(['first_name' => 'Ana', 'last_name' => 'Reyes', 'email' => 'pp@example.com', 'password' => 'Passw0rd!', 'user_type' => 'Teacher']);
        $this->teacher = Teacher::create(['user_id' => $user->id, 'school_name' => 'Rizal ES', 'employee_id' => 'PP1', 'status' => 'Active', 'grades_handled' => ['Grade 1']]);
        $this->class = SchoolClass::create(['teacher_id' => $this->teacher->id, 'name' => 'Sampaguita', 'grade_level' => 'Grade 1', 'section' => 'Sampaguita', 'school_year' => SchoolClass::currentSchoolYear()]);
        $this->kid = Learner::create([
            'learner_code' => LearnerCode::generate(), 'class_id' => $this->class->id, 'first_name' => 'Ana', 'last_name' => 'Cruz', 'grade_level' => 'Grade 1',
            'pin' => '1234', 'avatar_id' => 'A', 'mastery_level' => 'Developing', 'points' => 0, 'streak' => 0, 'reading_rung' => 3,
        ]);
        ReadingSession::create([
            'learner_id' => $this->kid->id, 'activity_id' => app(DiagnosticBank::class)->idsByRung()['letters'][0],
            'session_type' => 'Diagnostic', 'initiated_by' => 'Parent', 'accuracy_percent' => 80,
        ]);
        config(['services.reading_ai.url' => 'https://reading.test']);
    }

    private function activity(array $o = []): Activity
    {
        $activity = Activity::create($o + [
            'created_by_teacher_id' => $this->teacher->id, 'grade_level' => 'Grade 1', 'competency' => 'fluency', 'competency_label' => 'Reading Fluency',
            'activity_type' => 'sentence_reading', 'difficulty_tier' => 'Easy', 'title' => 'The Dog', 'instructions' => 'Read.',
            'passage_text' => 'The dog ran.', 'reference_text' => 'The dog ran.', 'word_count' => 3, 'status' => 'Approved',
        ]);
        ActivityAssignment::create(['activity_id' => $activity->id, 'class_id' => $this->class->id, 'assigned_by_teacher_id' => $this->teacher->id]);

        return $activity;
    }

    private function token(): string
    {
        return $this->kid->createToken('phone')->plainTextToken;
    }

    private function fakeReading(array $words): void
    {
        Http::fake(['reading.test/*' => Http::response([
            'accuracy' => [
                'accuracy_score' => 100, 'spoken_word_count' => count($words), 'substitutions' => 0, 'deletions' => 0, 'insertions' => 0,
                'word_feedback' => array_map(fn (string $w) => ['reference' => $w, 'spoken' => $w, 'status' => 'correct'], $words),
            ],
            'speed' => ['wcpm' => 40], 'prosody' => ['prosody_score' => 50],
            'word_timestamps' => array_map(fn (string $w) => ['word' => $w, 'start' => 0, 'end' => 0.5, 'confidence' => 0.9], $words),
        ])]);
    }

    public function test_the_story_picture_comes_with_the_story_until_the_counted_reading(): void
    {
        $story = $this->activity(['picture' => 'dog']);
        $plain = $this->activity(['title' => 'Mother', 'passage_text' => 'I love my mother.', 'reference_text' => 'I love my mother.']);
        $token = $this->token();

        $this->withToken($token)->getJson("/api/learner/activities/{$story->id}")->assertOk()
            ->assertJsonPath('picture', url('api/pictures/sound-hunt/dog'));
        $this->withToken($token)->getJson("/api/learner/activities/{$story->id}?stage=real")->assertOk()->assertJsonPath('picture', null);
        $this->withToken($token)->getJson("/api/learner/activities/{$plain->id}")->assertOk()->assertJsonPath('picture', null);
    }

    public function test_the_single_words_show_their_pictures_after_the_reading(): void
    {
        $words = $this->activity(['activity_type' => 'word_reading', 'word_pictures' => true, 'title' => 'Pet words', 'passage_text' => 'dog market', 'reference_text' => 'dog market', 'word_count' => 2]);
        $this->fakeReading(['dog', 'market']);

        $this->withToken($this->token())->post("/api/learner/activities/{$words->id}/record", ['audio' => UploadedFile::fake()->create('a.webm', 20, 'audio/webm')], ['Accept' => 'application/json'])
            ->assertOk()->assertJsonPath('wordPictures.0', url('api/pictures/sound-hunt/dog'))->assertJsonMissingPath('wordPictures.1');
    }

    public function test_the_shelf_gives_the_book_sticker_the_reread_pictures_and_the_covers(): void
    {
        $story = $this->activity(['picture' => 'dog']);
        $words = $this->activity(['activity_type' => 'word_reading', 'word_pictures' => true, 'title' => 'Pet words', 'passage_text' => 'dog', 'reference_text' => 'dog', 'word_count' => 1]);
        foreach ([$story, $words] as $done) {
            ReadingSession::create(['learner_id' => $this->kid->id, 'activity_id' => $done->id, 'session_type' => 'Practice', 'initiated_by' => 'Teacher', 'accuracy_percent' => 90]);
        }
        $token = $this->token();

        $shelf = $this->withToken($token)->getJson('/api/learner/bookshelf')->assertOk();
        $this->assertSame(url('api/pictures/sound-hunt/dog'), collect($shelf->json('books'))->firstWhere('id', $story->id)['picture']);
        $this->assertNull(collect($shelf->json('books'))->firstWhere('id', $words->id)['picture']);
        $this->assertNotEmpty($shelf->json('library'));
        foreach ($shelf->json('library') as $book) {
            $this->assertSame(url("api/pictures/covers/{$book['slug']}"), $book['cover']);
        }

        $this->withToken($token)->getJson("/api/learner/bookshelf/{$story->id}")->assertOk()->assertJsonPath('picture', url('api/pictures/sound-hunt/dog'));

        $this->fakeReading(['dog']);
        $this->withToken($token)->post("/api/learner/bookshelf/{$words->id}/reread", ['audio' => UploadedFile::fake()->create('a.webm', 20, 'audio/webm')], ['Accept' => 'application/json'])
            ->assertOk()->assertJsonPath('wordPictures.0', url('api/pictures/sound-hunt/dog'));
    }

    private function teacherToken(): string
    {
        return $this->teacher->user->createToken('phone')->plainTextToken;
    }

    public function test_the_teacher_sees_changes_and_removes_a_story_picture_on_the_phone(): void
    {
        $story = $this->activity(['picture' => 'dog']);
        $token = $this->teacherToken();
        $open = "/api/teacher/activities/{$story->id}";

        $block = $this->withToken($token)->getJson($open)->assertOk()->json('picture');
        $this->assertSame('story', $block['kind']);
        $this->assertSame('dog', $block['word']);
        $this->assertSame(url('api/pictures/sound-hunt/dog'), $block['url']);
        $this->assertTrue($block['canChange']);
        $this->assertContains(['word' => 'hen', 'url' => url('api/pictures/sound-hunt/hen')], $block['options']);
        $this->assertSame('dog', $block['options'][0]['word'], 'A word of the text is offered first.');

        $this->withToken($token)->postJson("{$open}/picture", ['picture' => 'hen'])->assertOk()->assertJsonPath('message', 'Picture saved.');
        $this->assertSame('hen', $story->refresh()->picture);
        $this->withToken($token)->postJson("{$open}/picture", ['picture' => ''])->assertOk()->assertJsonPath('message', 'Picture removed.');
        $this->assertNull($story->refresh()->picture);
        $this->withToken($token)->postJson("{$open}/picture", ['picture' => 'spaceship'])->assertStatus(422);
    }

    public function test_the_teacher_turns_word_pictures_on_and_off_on_the_phone(): void
    {
        $words = $this->activity(['activity_type' => 'word_reading', 'word_pictures' => true, 'title' => 'Pet words', 'passage_text' => 'dog hen', 'reference_text' => 'dog hen', 'word_count' => 2]);
        $token = $this->teacherToken();
        $open = "/api/teacher/activities/{$words->id}";

        $block = $this->withToken($token)->getJson($open)->assertOk()->json('picture');
        $this->assertSame('words', $block['kind']);
        $this->assertTrue($block['on']);
        $this->assertSame([url('api/pictures/sound-hunt/dog'), url('api/pictures/sound-hunt/hen')], $block['strip']);

        $this->withToken($token)->postJson("{$open}/picture", ['word_pictures' => false])->assertOk()->assertJsonPath('picture.on', false);
        $this->assertFalse((bool) $words->refresh()->word_pictures);
    }

    public function test_another_teacher_cannot_change_the_picture_and_a_rejected_activity_keeps_it(): void
    {
        $story = $this->activity(['picture' => 'dog']);
        $other = User::create(['first_name' => 'Ben', 'last_name' => 'Santos', 'email' => 'pp2@example.com', 'password' => 'Passw0rd!', 'user_type' => 'Teacher']);
        Teacher::create(['user_id' => $other->id, 'school_name' => 'Rizal ES', 'employee_id' => 'PP2', 'status' => 'Active', 'grades_handled' => ['Grade 1']]);

        $this->withToken($other->createToken('phone')->plainTextToken)->postJson("/api/teacher/activities/{$story->id}/picture", ['picture' => 'hen'])->assertNotFound();
        $this->assertSame('dog', $story->refresh()->picture);

        $story->update(['status' => 'Rejected']);
        app('auth')->forgetGuards();
        $this->withToken($this->teacherToken())->getJson("/api/teacher/activities/{$story->id}")->assertOk()->assertJsonPath('picture.canChange', false);
        $this->withToken($this->teacherToken())->postJson("/api/teacher/activities/{$story->id}/picture", ['picture' => 'hen'])->assertForbidden();
        $this->assertSame('dog', $story->refresh()->picture);
    }

    public function test_a_cover_is_served_without_a_sign_in_and_only_for_a_real_story(): void
    {
        $this->get('/api/pictures/covers/the-red-hat')->assertOk()->assertHeader('Content-Type', 'image/svg+xml');
        $this->get('/api/pictures/covers/no-such-story')->assertNotFound();
        $this->get('/api/pictures/covers/..%2F..%2Ffavicon')->assertNotFound();
    }
}
