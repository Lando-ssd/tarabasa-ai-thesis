<?php

namespace Tests\Feature;

use App\Models\Learner;
use App\Models\PracticeItem;
use App\Models\PracticeItemHide;
use App\Models\SchoolClass;
use App\Models\Teacher;
use App\Models\User;
use App\Services\PracticeGameService;
use App\Support\LearnerCode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The phone app's "Practice words" screen (/api/teacher/practice): the same lists and the same rules as the website, over JSON, plus what a
 * child's game data now carries (the new lists a phone built before this round simply ignores).
 */
class PracticeMaterialApiTest extends TestCase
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
        $user = User::create(['first_name' => 'Ana', 'last_name' => "Reyes{$n}", 'email' => "pma{$n}@example.com", 'password' => 'Passw0rd!', 'user_type' => 'Teacher']);
        $user->forceFill(['email_verified_at' => now()])->save();
        $teacher = Teacher::create(['user_id' => $user->id, 'school_name' => 'Rizal ES', 'employee_id' => "PA{$n}", 'status' => $status, 'free_generation_credits_remaining' => 2]);

        return [$user, $teacher, $user->createToken('mobile')->plainTextToken];
    }

    private function parentToken(): string
    {
        $n = ++$this->seq;
        $user = User::create(['first_name' => 'Pat', 'last_name' => "Parent{$n}", 'email' => "pmp{$n}@example.com", 'password' => 'Passw0rd!', 'user_type' => 'Parent']);
        $user->forceFill(['email_verified_at' => now()])->save();

        return $user->createToken('mobile')->plainTextToken;
    }

    // ------------------------------------------------------------- who may use it

    public function test_only_a_teacher_token_reaches_the_screen(): void
    {
        $this->getJson('/api/teacher/practice')->assertUnauthorized();
        $this->api($this->parentToken())->getJson('/api/teacher/practice')->assertForbidden();
    }

    public function test_a_pending_teacher_can_look_but_every_change_is_refused(): void
    {
        [, , $token] = $this->teacher('Pending');
        $cat = PracticeItem::starter()->where('text', 'cat')->first();

        $this->api($token)->getJson('/api/teacher/practice')->assertOk()->assertJsonPath('canChange', false);

        $this->api($token)->postJson('/api/teacher/practice/words', ['word' => 'farm'])->assertForbidden();
        $this->api($token)->postJson('/api/teacher/practice/sentences', ['sentence' => 'The cow eats grass'])->assertForbidden();
        $this->api($token)->postJson("/api/teacher/practice/items/{$cat->id}/hide")->assertForbidden();
        $this->api($token)->postJson("/api/teacher/practice/items/{$cat->id}/unhide")->assertForbidden();
        $this->api($token)->deleteJson("/api/teacher/practice/items/{$cat->id}")->assertForbidden();
        $this->assertSame(0, PracticeItem::whereNotNull('teacher_id')->count());
        $this->assertSame(0, PracticeItemHide::count());
    }

    // ------------------------------------------------------------- the screen's data

    public function test_the_screen_carries_the_lists_levels_topics_and_limits(): void
    {
        [, , $token] = $this->teacher();

        $r = $this->api($token)->getJson('/api/teacher/practice')->assertOk();

        $r->assertJsonPath('canChange', true)->assertJsonPath('counts.words', 0)->assertJsonPath('limits.word', 200)
            ->assertJsonPath('levels.words.1', '3 letters')->assertJsonPath('levels.sentences.3', '8 to 12 words')
            ->assertJsonPath('topicOptions.0', ['key' => 'animals', 'label' => 'Animals']);
        $this->assertCount(20, $r->json('words.1'));
        $this->assertCount(16, $r->json('sentences.1'));
        $this->assertCount(5, $r->json('topics'));
        $this->assertSame("The team's draft", $r->json('topics.0.statusLine'));
    }

    // ------------------------------------------------------------- changes

    public function test_a_teacher_adds_a_word_and_the_answer_is_the_new_screen(): void
    {
        [, $teacher, $token] = $this->teacher();

        $r = $this->api($token)->postJson('/api/teacher/practice/words', ['word' => 'Farm', 'topic' => 'animals'])->assertCreated();

        $r->assertJsonPath('message', 'Added "farm" to Level 2.')->assertJsonPath('counts.words', 1);
        $this->assertContains('farm', array_column($r->json('words.2'), 'text'));
        $this->assertDatabaseHas('practice_items', ['text' => 'farm', 'teacher_id' => $teacher->id, 'topic_key' => 'animals']);
    }

    public function test_a_refused_word_is_a_422_with_the_reason(): void
    {
        [, , $token] = $this->teacher();

        $this->api($token)->postJson('/api/teacher/practice/words', ['word' => 'go'])->assertStatus(422)->assertJsonPath('errors.word.0', 'Too short. Games use words of 3 letters or more.');
        $this->api($token)->postJson('/api/teacher/practice/words', ['word' => 'cat'])->assertStatus(422)->assertJsonPath('errors.word.0', 'This word is already in the list.');
        $this->api($token)->postJson('/api/teacher/practice/words', [])->assertStatus(422)->assertJsonValidationErrors('word');
        $this->api($token)->postJson('/api/teacher/practice/words', ['word' => 'farm', 'topic' => 'weather'])->assertStatus(422)->assertJsonPath('errors.word.0', 'Pick a topic from the list.');
        $this->assertSame(0, PracticeItem::whereNotNull('teacher_id')->count());
    }

    public function test_a_teacher_adds_a_sentence_hides_a_starter_and_removes_their_own(): void
    {
        [, $teacher, $token] = $this->teacher();
        $cat = PracticeItem::starter()->where('text', 'cat')->first();

        $this->api($token)->postJson('/api/teacher/practice/sentences', ['sentence' => 'the cow eats grass'])->assertCreated()->assertJsonPath('counts.sentences', 1);
        $own = PracticeItem::ownedBy($teacher->id)->first();

        $r = $this->api($token)->postJson("/api/teacher/practice/items/{$cat->id}/hide")->assertOk();
        $this->assertTrue(collect($r->json('words.1'))->firstWhere('text', 'cat')['hidden']);

        $r = $this->api($token)->postJson("/api/teacher/practice/items/{$cat->id}/unhide")->assertOk();
        $this->assertFalse(collect($r->json('words.1'))->firstWhere('text', 'cat')['hidden']);

        $this->api($token)->deleteJson("/api/teacher/practice/items/{$own->id}")->assertOk()->assertJsonPath('counts.sentences', 0);
        $this->assertFalse(PracticeItem::whereKey($own->id)->exists());
    }

    public function test_another_teachers_items_and_starter_items_are_not_theirs_to_remove(): void
    {
        [, , $mine] = $this->teacher();
        [, $other, $otherToken] = $this->teacher();
        $theirs = $this->api($otherToken)->postJson('/api/teacher/practice/words', ['word' => 'farm'])->json('words.2');
        $theirId = collect($theirs)->firstWhere('text', 'farm')['id'];
        $cat = PracticeItem::starter()->where('text', 'cat')->first();

        $this->api($mine)->deleteJson("/api/teacher/practice/items/{$theirId}")->assertNotFound();
        $this->api($mine)->deleteJson("/api/teacher/practice/items/{$cat->id}")->assertNotFound();
        $this->api($mine)->postJson("/api/teacher/practice/items/{$theirId}/topic", ['topic' => 'food'])->assertNotFound();
        $this->api($mine)->postJson("/api/teacher/practice/items/{$theirId}/hide")->assertNotFound();

        $this->assertTrue(PracticeItem::whereKey($theirId)->exists());
        $this->assertNull(PracticeItem::find($theirId)->topic_key);
    }

    public function test_hiding_below_the_starter_minimum_is_a_422_with_the_reason(): void
    {
        [, , $token] = $this->teacher();
        $words = PracticeItem::starter()->ofKind('word')->where('level', 1)->orderBy('id')->get();
        foreach ($words->take(5) as $w) {
            $this->api($token)->postJson("/api/teacher/practice/items/{$w->id}/hide")->assertOk();
        }

        $this->api($token)->postJson("/api/teacher/practice/items/{$words[5]->id}/hide")->assertStatus(422)
            ->assertJsonPath('errors.item.0', 'Keep at least 15 starter words in each level, so every game has enough to use.');
    }

    public function test_the_topic_of_a_teachers_own_word_can_be_changed_and_cleared(): void
    {
        [, , $token] = $this->teacher();
        $word = collect($this->api($token)->postJson('/api/teacher/practice/words', ['word' => 'farm'])->json('words.2'))->firstWhere('text', 'farm');

        $this->api($token)->postJson("/api/teacher/practice/items/{$word['id']}/topic", ['topic' => 'nature'])->assertOk()->assertJsonPath('message', 'Topic saved.');
        $this->assertSame('nature', PracticeItem::find($word['id'])->topic_key);

        // Leaving the field out is refused; only an empty value means "no topic".
        $this->api($token)->postJson("/api/teacher/practice/items/{$word['id']}/topic", [])->assertStatus(422)->assertJsonValidationErrors('topic');
        $this->assertSame('nature', PracticeItem::find($word['id'])->topic_key);

        $this->api($token)->postJson("/api/teacher/practice/items/{$word['id']}/topic", ['topic' => ''])->assertOk();
        $this->assertNull(PracticeItem::find($word['id'])->topic_key);
    }

    // ------------------------------------------------------------- what the games get

    public function test_a_childs_game_data_carries_the_class_words_and_sentences_in_the_phones_shape(): void
    {
        [, $teacher, $token] = $this->teacher();
        $this->api($token)->postJson('/api/teacher/practice/words', ['word' => 'farm', 'topic' => 'animals'])->assertCreated();
        $this->api($token)->postJson('/api/teacher/practice/sentences', ['sentence' => 'The cow eats grass'])->assertCreated();
        $class = SchoolClass::create(['teacher_id' => $teacher->id, 'name' => 'A', 'grade_level' => 'Grade 1', 'section' => 'A', 'school_year' => SchoolClass::currentSchoolYear()]);
        $kid = Learner::create([
            'learner_code' => LearnerCode::generate(), 'class_id' => $class->id, 'first_name' => 'Mia', 'last_name' => 'Cruz', 'grade_level' => 'Grade 1', 'pin' => '1234',
            'avatar_id' => 'A', 'mastery_level' => 'Developing', 'reading_rung' => 2, 'interests' => ['animals'],
        ]);

        $service = app(PracticeGameService::class);
        $words = $service->wordLevels($kid)[2];
        $sentences = $service->sentenceLevels($kid)[1];

        // Every key an older phone reads is still there; the new ones sit beside them.
        foreach (['struggling', 'fallback', 'favoured'] as $old) {
            $this->assertArrayHasKey($old, $words);
        }
        foreach (['preferred', 'fallback'] as $old) {
            $this->assertArrayHasKey($old, $sentences);
        }
        $this->assertSame(['farm'], $words['classWords']);
        $this->assertContains('farm', $words['topicWords']);
        $this->assertContains('farm', $words['fallback']);
        $this->assertSame(['The cow eats grass.'], $sentences['classSentences']);
        $this->assertContains('The cow eats grass.', $sentences['fallback']);
    }
}
