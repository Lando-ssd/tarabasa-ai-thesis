<?php

namespace Tests\Feature;

use App\Models\Learner;
use App\Models\ParentAccount;
use App\Models\PersonalWordBank;
use App\Models\ReadingSession;
use App\Models\SchoolClass;
use App\Models\Teacher;
use App\Models\User;
use App\Services\DiagnosticBank;
use App\Services\WordBank;
use App\Support\LearnerCode;
use App\Support\WordPictures;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * "My words": the words a child missed, practised one at a time. A right try earns one dot a day, three dots and the word is
 * learned. A picture shows only after the child has tried. A teacher (or a parent, when the child has no teacher) can remove
 * a word, and a removed word stays removed.
 */
class MyWordsTest extends TestCase
{
    use RefreshDatabase;

    private int $seq = 0;

    // ------------------------------------------------------------- the people

    private function child(?SchoolClass $class = null, string $first = 'Ana'): Learner
    {
        $kid = Learner::create([
            'learner_code' => LearnerCode::generate(), 'class_id' => $class?->id, 'first_name' => $first, 'last_name' => 'Cruz', 'grade_level' => 'Grade 1',
            'pin' => '1234', 'avatar_id' => 'A', 'mastery_level' => 'Developing', 'points' => 40, 'streak' => 3, 'reading_rung' => 2,
        ]);

        // A finished first check, which the games are behind.
        ReadingSession::create([
            'learner_id' => $kid->id, 'activity_id' => app(DiagnosticBank::class)->idsByRung()['letters'][0],
            'session_type' => 'Diagnostic', 'initiated_by' => 'Parent', 'accuracy_percent' => 80,
        ]);
        config(['services.reading_ai.url' => 'https://reading.test']);

        return $kid;
    }

    private function teacherWithClass(): array
    {
        $n = ++$this->seq;
        $user = User::create(['first_name' => 'Ana', 'last_name' => "Reyes{$n}", 'email' => "mw{$n}@example.com", 'password' => 'Passw0rd!', 'user_type' => 'Teacher']);
        $user->forceFill(['email_verified_at' => now()])->save();
        $teacher = Teacher::create(['user_id' => $user->id, 'school_name' => 'Rizal ES', 'employee_id' => "MW{$n}", 'status' => 'Active', 'free_generation_credits_remaining' => 2, 'grades_handled' => ['Grade 1']]);
        $class = SchoolClass::create(['teacher_id' => $teacher->id, 'name' => 'Sampaguita', 'grade_level' => 'Grade 1', 'section' => 'Sampaguita', 'school_year' => SchoolClass::currentSchoolYear()]);

        return [$user, $class];
    }

    private function parentOf(Learner $kid): User
    {
        $n = ++$this->seq;
        $user = User::create(['first_name' => 'Pam', 'last_name' => 'Cruz', 'email' => "mwp{$n}@example.com", 'password' => 'Passw0rd!', 'user_type' => 'Parent']);
        $user->forceFill(['email_verified_at' => now()])->save();
        ParentAccount::create(['user_id' => $user->id])->learners()->attach($kid->id, ['relationship' => 'Mother', 'is_creator' => true]);

        return $user;
    }

    /** A word in the bank, with the scored reading it was missed in. $heard null means the child skipped it. */
    private function missed(Learner $kid, string $word, ?string $heard = null, array $o = []): PersonalWordBank
    {
        $session = ReadingSession::create([
            'learner_id' => $kid->id, 'activity_id' => app(DiagnosticBank::class)->idsByRung()['letters'][0], 'session_type' => 'Practice',
            'initiated_by' => 'Teacher', 'accuracy_percent' => 50,
            'word_feedback' => [['reference' => $word, 'spoken' => $heard, 'status' => $heard === null ? 'deletion' : 'substitution']],
        ]);

        return PersonalWordBank::create($o + [
            'learner_id' => $kid->id, 'session_id' => $session->id, 'word' => $word, 'mastery_status' => 'Struggling', 'times_drilled' => 0, 'last_reviewed' => now(),
        ]);
    }

    private function clip(): UploadedFile
    {
        return UploadedFile::fake()->create('word.webm', 20, 'audio/webm');
    }

    private function analysis(string $word, string $status, ?string $spoken = null): array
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

    private function hears(string $word, string $status = 'correct', ?string $spoken = null): void
    {
        Http::fake(['reading.test/*' => Http::response($this->analysis($word, $status, $spoken))]);
    }

    private function attempt(PersonalWordBank $entry)
    {
        return $this->post(route('learner.my-words.try', $entry), ['audio' => $this->clip()], ['Accept' => 'application/json']);
    }

    // ------------------------------------------------------------- what goes into the bank

    public function test_every_missed_word_from_a_reading_is_saved(): void
    {
        $kid = $this->child();
        $session = ReadingSession::where('learner_id', $kid->id)->firstOrFail();
        $feedback = array_map(fn ($w) => ['reference' => $w, 'spoken' => null, 'status' => 'deletion'], ['cat', 'dog', 'sun', 'hen', 'mug', 'bed', 'pig']);

        app(WordBank::class)->record($kid, $session, $feedback);

        $this->assertSame(7, PersonalWordBank::where('learner_id', $kid->id)->count());
    }

    public function test_a_removed_word_stays_removed_when_it_is_missed_again(): void
    {
        $kid = $this->child();
        $entry = $this->missed($kid, 'cat', 'cap');
        $entry->forceFill(['removed_at' => now()])->save();

        app(WordBank::class)->record($kid, $entry->session, [['reference' => 'cat', 'spoken' => 'cap', 'status' => 'substitution']]);

        $this->assertSame(1, PersonalWordBank::where('learner_id', $kid->id)->where('word', 'cat')->count());
        $this->assertNotNull($entry->fresh()->removed_at);
        $this->assertCount(0, app(WordBank::class)->practiceWords($kid));
        $this->assertNotSame('balloon-pop', $kid->fresh()->recommendedGameFocus()['game'] ?? null);
    }

    public function test_a_learned_word_missed_again_comes_back_with_no_dots(): void
    {
        $kid = $this->child();
        $entry = $this->missed($kid, 'cat', 'cap', ['mastery_status' => 'Mastered', 'times_drilled' => 3]);
        $entry->forceFill(['practised_on' => '2026-01-05'])->save();

        app(WordBank::class)->record($kid, $entry->session, [['reference' => 'cat', 'spoken' => 'cap', 'status' => 'substitution']]);

        $this->assertSame(['Struggling', 0], [$entry->fresh()->mastery_status, $entry->fresh()->times_drilled]);
        $this->assertNull($entry->fresh()->practised_on);
    }

    // ------------------------------------------------------------- the child's screens

    public function test_the_games_page_offers_my_words_with_the_count(): void
    {
        $kid = $this->child();
        $this->missed($kid, 'cat', 'cap');
        $this->missed($kid, 'hat');

        $this->actingAs($kid, 'learner')->get(route('learner.games.index'))->assertOk()
            ->assertSee('My words')->assertSee('2 words to practise')->assertSee(route('learner.my-words.index'), false);
    }

    public function test_the_list_shows_what_tara_heard_and_no_picture_yet(): void
    {
        $kid = $this->child();
        $this->missed($kid, 'cat', 'cap');
        $this->missed($kid, 'hat');

        $this->actingAs($kid, 'learner')->get(route('learner.my-words.index'))->assertOk()
            ->assertSee('cat')->assertSee('Tara heard “cap”')->assertSee('hat')->assertSee('You skipped it')
            ->assertDontSee('images/sound-hunt/cat.svg', false)->assertDontSee('images/sound-hunt/hat.svg', false);
    }

    public function test_a_word_the_app_does_not_teach_is_never_shown_back_to_the_child(): void
    {
        $kid = $this->child();
        $this->missed($kid, 'cat', 'zzxqv');

        $this->actingAs($kid, 'learner')->get(route('learner.my-words.index'))->assertOk()
            ->assertSee('Not quite yet')->assertDontSee('zzxqv');
    }

    public function test_learned_words_show_their_picture_when_there_is_one(): void
    {
        $kid = $this->child();
        $this->missed($kid, 'bed', 'bad', ['mastery_status' => 'Mastered', 'times_drilled' => 3]);
        $this->missed($kid, 'market', null, ['mastery_status' => 'Mastered', 'times_drilled' => 3]);

        $this->actingAs($kid, 'learner')->get(route('learner.my-words.index', ['tab' => 'learned']))->assertOk()
            ->assertSee('images/sound-hunt/bed.svg', false)->assertSee('market')->assertSee('CC BY-SA 4.0')
            ->assertDontSee('images/sound-hunt/market.svg', false);
    }

    public function test_no_words_yet_says_so_and_points_to_reading(): void
    {
        $kid = $this->child();

        $this->actingAs($kid, 'learner')->get(route('learner.my-words.index'))->assertOk()
            ->assertSee('No words yet')->assertSee(route('learner.activity.find'), false);
    }

    public function test_the_practice_page_shows_the_word_with_tara_and_no_picture(): void
    {
        $kid = $this->child();
        $entry = $this->missed($kid, 'cat', 'cap');

        $this->actingAs($kid, 'learner')->get(route('learner.my-words.practise', ['word' => $entry->id]))->assertOk()
            ->assertSee('id="micBtn"', false)->assertSee('tara-owl-head', false)->assertSee('tarabasaListenForText', false)
            ->assertSee('id="mwLead">Read</p>', false)->assertDontSee('Read this word')->assertDontSee('Tap and say it')
            ->assertDontSee('images/sound-hunt/cat.svg', false);
    }

    public function test_the_practice_page_goes_back_to_the_list_when_there_is_nothing_to_practise(): void
    {
        $kid = $this->child();

        $this->actingAs($kid, 'learner')->get(route('learner.my-words.practise'))->assertRedirect(route('learner.my-words.index'));
    }

    // ------------------------------------------------------------- a try

    public function test_a_right_try_earns_one_dot_a_day_and_three_days_learn_the_word(): void
    {
        $this->travelTo(now()->startOfDay()->addHours(2));
        $kid = $this->child();
        $entry = $this->missed($kid, 'cat', 'cap');
        $this->hears('cat');
        $this->actingAs($kid, 'learner');

        $this->attempt($entry)->assertOk()->assertJson(['status' => 'heard', 'dots' => 1, 'learned' => false])
            ->assertJsonPath('picture', asset('images/sound-hunt/cat.svg'));
        // The same day again: heard, but no second dot.
        $this->attempt($entry)->assertOk()->assertJson(['status' => 'heard', 'dots' => 1, 'learned' => false]);
        $this->assertSame('Improving', $entry->fresh()->mastery_status);

        $this->travel(1)->days();
        $this->attempt($entry)->assertJson(['dots' => 2, 'learned' => false]);
        $this->travel(1)->days();
        $this->attempt($entry)->assertJson(['dots' => 3, 'learned' => true]);

        $this->assertSame('Mastered', $entry->fresh()->mastery_status);
        // Games stay free play: no points, streak or level moved.
        $this->assertSame([40, 3, 2], [$kid->fresh()->points, $kid->fresh()->streak, $kid->fresh()->reading_rung]);
    }

    public function test_scored_readings_also_give_at_most_one_dot_a_day(): void
    {
        $this->travelTo(now()->startOfDay()->addHours(2));
        $kid = $this->child();
        $entry = $this->missed($kid, 'cat', 'cap');
        $right = fn () => app(WordBank::class)->record($kid, $entry->session, [['reference' => 'cat', 'spoken' => 'cat', 'status' => 'correct']]);

        $right();
        $right();
        $this->assertSame(['Improving', 1], [$entry->fresh()->mastery_status, $entry->fresh()->times_drilled]);

        // A try in "My words" the same day adds no second dot either.
        $this->hears('cat');
        $this->actingAs($kid, 'learner');
        $this->attempt($entry)->assertOk()->assertJson(['status' => 'heard', 'dots' => 1]);

        $this->travel(1)->days();
        $right();
        $this->travel(1)->days();
        $right();
        $this->assertSame(['Mastered', 3], [$entry->fresh()->mastery_status, $entry->fresh()->times_drilled]);
    }

    public function test_a_wrong_try_says_what_tara_heard_and_changes_nothing(): void
    {
        $kid = $this->child();
        $entry = $this->missed($kid, 'cat', 'cap');
        $this->hears('cat', 'substitution', 'cap');

        $this->actingAs($kid, 'learner');
        $this->attempt($entry)->assertOk()->assertJson(['status' => 'again', 'heard' => 'cap', 'dots' => 0, 'learned' => false])
            ->assertJsonPath('picture', asset('images/sound-hunt/cat.svg'));

        $this->assertSame(['Struggling', 0], [$entry->fresh()->mastery_status, $entry->fresh()->times_drilled]);
    }

    public function test_a_recording_that_could_not_be_heard_is_not_judged(): void
    {
        $kid = $this->child();
        $entry = $this->missed($kid, 'cat', 'cap');
        Http::fake(['reading.test/*' => Http::response(['detail' => 'Audio is silent or nearly silent.'], 422)]);

        $this->actingAs($kid, 'learner');
        $this->attempt($entry)->assertOk()->assertJson(['status' => 'again', 'judged' => false, 'picture' => null, 'dots' => 0]);
    }

    public function test_the_practice_page_knows_which_words_have_a_picture_without_sending_it(): void
    {
        $kid = $this->child();
        $market = $this->missed($kid, 'market');
        $this->missed($kid, 'cat', 'cap');

        $this->actingAs($kid, 'learner')->get(route('learner.my-words.practise', ['word' => $market->id]))->assertOk()
            ->assertViewHas('words', fn ($words) => [$words[0]['word'], $words[0]['hasPicture'], $words[1]['word'], $words[1]['hasPicture']] === ['market', false, 'cat', true])
            ->assertDontSee('images/sound-hunt/cat.svg', false);
    }

    public function test_no_dot_when_the_listening_service_cannot_be_reached(): void
    {
        $kid = $this->child();
        $entry = $this->missed($kid, 'cat', 'cap');
        Http::fake(['reading.test/*' => fn () => throw new ConnectionException('down')]);

        $this->actingAs($kid, 'learner');
        $this->attempt($entry)->assertOk()->assertJson(['status' => 'unavailable', 'dots' => 0, 'heard' => null, 'picture' => null]);

        $this->assertSame(0, $entry->fresh()->times_drilled);
    }

    public function test_a_child_cannot_try_another_childs_word_or_a_removed_one(): void
    {
        $kid = $this->child();
        $theirs = $this->missed($this->child(null, 'Ben'), 'cat', 'cap');
        $gone = $this->missed($kid, 'sun', 'son');
        $gone->forceFill(['removed_at' => now()])->save();
        $this->hears('cat');
        $this->actingAs($kid, 'learner');

        $this->attempt($theirs)->assertNotFound();
        $this->attempt($gone)->assertNotFound();
        $this->assertSame(0, $theirs->fresh()->times_drilled);
    }

    // ------------------------------------------------------------- the teacher and the parent

    public function test_the_teacher_sees_the_words_and_can_remove_and_undo_one(): void
    {
        [$user, $class] = $this->teacherWithClass();
        $kid = $this->child($class);
        $entry = $this->missed($kid, 'cat', 'cap');

        $this->actingAs($user)->get(route('teacher.classes.index'))->assertOk()
            ->assertSee('Words to practise')->assertSee(route('teacher.classes.words.remove', [$class, $kid, $entry]), false);

        $this->actingAs($user)->post(route('teacher.classes.words.remove', [$class, $kid, $entry]))->assertRedirect();
        $this->assertNotNull($entry->fresh()->removed_at);
        $this->assertCount(0, app(WordBank::class)->practiceWords($kid));

        $this->actingAs($user)->get(route('teacher.classes.index'))->assertSee(route('teacher.classes.words.restore', [$class, $kid, $entry]), false);
        $this->actingAs($user)->post(route('teacher.classes.words.restore', [$class, $kid, $entry]))->assertRedirect();
        $this->assertNull($entry->fresh()->removed_at);
    }

    public function test_another_teacher_cannot_remove_the_word(): void
    {
        [, $class] = $this->teacherWithClass();
        [$other, $otherClass] = $this->teacherWithClass();
        $kid = $this->child($class);
        $entry = $this->missed($kid, 'cat', 'cap');

        $this->actingAs($other)->post(route('teacher.classes.words.remove', [$class, $kid, $entry]))->assertForbidden();
        // Nor by naming their own class with someone else's learner or word.
        $this->actingAs($other)->post(route('teacher.classes.words.remove', [$otherClass, $kid, $entry]))->assertNotFound();
        $this->assertNull($entry->fresh()->removed_at);
    }

    public function test_the_parent_can_remove_a_word_only_when_the_child_has_no_class(): void
    {
        $kid = $this->child();
        $entry = $this->missed($kid, 'cat', 'cap');
        $parent = $this->parentOf($kid);

        $this->actingAs($parent)->get(route('parent.children.index'))->assertOk()
            ->assertSee('Words to practise')->assertSee(route('parent.children.words.remove', [$kid, $entry]), false);
        $this->actingAs($parent)->post(route('parent.children.words.remove', [$kid, $entry]))->assertRedirect();
        $this->assertNotNull($entry->fresh()->removed_at);
        $this->actingAs($parent)->post(route('parent.children.words.restore', [$kid, $entry]))->assertRedirect();
        $this->assertNull($entry->fresh()->removed_at);

        [, $class] = $this->teacherWithClass();
        $kid->update(['class_id' => $class->id]);

        $this->actingAs($parent)->get(route('parent.children.index'))->assertOk()
            ->assertSee('Words to practise')->assertDontSee(route('parent.children.words.remove', [$kid, $entry]), false);
        $this->actingAs($parent)->post(route('parent.children.words.remove', [$kid, $entry]))->assertForbidden();
        $this->assertNull($entry->fresh()->removed_at);
    }

    public function test_a_parent_cannot_remove_a_word_of_a_child_that_is_not_theirs(): void
    {
        $kid = $this->child();
        $entry = $this->missed($kid, 'cat', 'cap');
        $stranger = $this->parentOf($this->child(null, 'Ben'));

        $this->actingAs($stranger)->post(route('parent.children.words.remove', [$kid, $entry]))->assertNotFound();
        $this->assertNull($entry->fresh()->removed_at);
    }

    // ------------------------------------------------------------- pictures and the public page

    public function test_pictures_are_only_given_for_words_that_have_the_right_one(): void
    {
        $this->assertSame(asset('images/sound-hunt/cat.svg'), WordPictures::url('cat'));
        $this->assertNull(WordPictures::url('market'));   // no symbol for it
        $this->assertNotNull(WordPictures::url('basket'));
        $this->assertNull(WordPictures::url('can'));   // our picture is a tin can, not the word in "I can read"
        $this->assertNull(WordPictures::url('../secret'));
    }

    public function test_the_public_page_explains_my_words(): void
    {
        $this->get(route('how-it-works'))->assertOk()
            ->assertSee('My words')->assertSee('one dot a day')
            ->assertSee('every word the child missed goes into their word bank')
            ->assertDontSee('new words, so one hard passage cannot flood the bank');
    }

    // ------------------------------------------------------------- the phone app (the same rules over the API)

    private function api(Learner|User $who): static
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($who->createToken('mobile')->plainTextToken);
    }

    private function phoneTry(Learner $kid, PersonalWordBank $entry)
    {
        return $this->api($kid)->post("/api/learner/words/{$entry->id}/try", ['audio' => $this->clip()], ['Accept' => 'application/json']);
    }

    public function test_the_phone_gets_the_childs_words_with_no_picture_before_a_try(): void
    {
        $kid = $this->child();
        $cat = $this->missed($kid, 'cat', 'cap');
        $this->missed($kid, 'market');
        $this->missed($kid, 'bed', 'bad', ['mastery_status' => 'Mastered', 'times_drilled' => 3]);

        $res = $this->api($kid)->getJson('/api/learner/words')->assertOk()
            ->assertJsonPath('dotsToLearn', 3)->assertJsonPath('perSitting', 10)
            ->assertJsonPath('learned.0.word', 'bed')
            ->assertJsonPath('learned.0.picture', url('api/pictures/sound-hunt/bed'));
        $words = collect($res->json('toPractise'))->keyBy('word');

        $this->assertSame(['id' => $cat->id, 'word' => 'cat', 'note' => 'Tara heard “cap”', 'dots' => 0, 'hasPicture' => true], $words['cat']);
        $this->assertSame(['You skipped it', false], [$words['market']['note'], $words['market']['hasPicture']]);
        $this->assertStringNotContainsString('sound-hunt\/cat', $res->getContent());

        // The address the phone is given really serves a picture.
        $this->get('/api/pictures/sound-hunt/bed')->assertOk()->assertHeader('Content-Type', 'image/svg+xml');
    }

    public function test_the_phones_games_screen_carries_the_word_counts(): void
    {
        $kid = $this->child();
        $this->missed($kid, 'cat', 'cap');
        $this->missed($kid, 'bed', 'bad', ['mastery_status' => 'Mastered', 'times_drilled' => 3]);

        $this->api($kid)->getJson('/api/learner/games')->assertOk()->assertJsonPath('myWords', ['toPractise' => 1, 'learned' => 1]);
    }

    public function test_a_try_from_the_phone_follows_the_same_rules(): void
    {
        $kid = $this->child();
        $entry = $this->missed($kid, 'cat', 'cap');
        $this->hears('cat');

        $this->phoneTry($kid, $entry)->assertOk()
            ->assertJson(['status' => 'heard', 'judged' => true, 'dots' => 1, 'learned' => false])
            ->assertJsonPath('picture', url('api/pictures/sound-hunt/cat'));
        $this->phoneTry($kid, $entry)->assertOk()->assertJson(['dots' => 1]);

        $this->assertSame([40, 3, 2], [$kid->fresh()->points, $kid->fresh()->streak, $kid->fresh()->reading_rung]);
    }

    public function test_the_phone_cannot_try_another_childs_word_or_a_removed_one(): void
    {
        $kid = $this->child();
        $theirs = $this->missed($this->child(), 'cat', 'cap');
        $removed = $this->missed($kid, 'hat');
        $removed->forceFill(['removed_at' => now()])->save();
        Http::fake();

        $this->phoneTry($kid, $theirs)->assertNotFound();
        $this->phoneTry($kid, $removed)->assertNotFound();
        Http::assertNothingSent();
    }

    public function test_a_teacher_sees_and_removes_words_on_the_phone(): void
    {
        [$teacher, $class] = $this->teacherWithClass();
        $kid = $this->child();
        $kid->forceFill(['class_id' => $class->id])->save();
        $entry = $this->missed($kid, 'cat', 'cap');
        $this->missed($kid, 'hat');
        $base = "/api/teacher/classes/{$class->id}/learners/{$kid->id}";

        $res = $this->api($teacher)->getJson($base)->assertOk()->assertJsonPath('words.canChange', true)->assertJsonPath('words.dotsToLearn', 3);
        $rows = collect($res->json('words.items'))->keyBy('word');
        $this->assertSame(['id' => $entry->id, 'word' => 'cat', 'kind' => 'heard', 'heard' => 'cap', 'dots' => 0], $rows['cat']);
        $this->assertSame('skipped', $rows['hat']['kind']);
        $this->assertSame([], $res->json('words.removed'));

        $this->api($teacher)->postJson("{$base}/words/{$entry->id}/remove")->assertOk()
            ->assertJsonPath('words.removed.0.word', 'cat')->assertJsonCount(1, 'words.items');
        $this->assertNotNull($entry->fresh()->removed_at);

        $this->api($teacher)->postJson("{$base}/words/{$entry->id}/restore")->assertOk()->assertJsonCount(2, 'words.items');
        $this->assertNull($entry->fresh()->removed_at);
    }

    public function test_another_teacher_cannot_remove_a_word_from_the_phone(): void
    {
        [, $class] = $this->teacherWithClass();
        [$stranger] = $this->teacherWithClass();
        $kid = $this->child();
        $kid->forceFill(['class_id' => $class->id])->save();
        $entry = $this->missed($kid, 'cat', 'cap');

        $this->api($stranger)->postJson("/api/teacher/classes/{$class->id}/learners/{$kid->id}/words/{$entry->id}/remove")->assertNotFound();
        $this->api($kid)->postJson("/api/teacher/classes/{$class->id}/learners/{$kid->id}/words/{$entry->id}/remove")->assertForbidden();
        $this->assertNull($entry->fresh()->removed_at);
    }

    public function test_a_parent_sees_words_on_the_phone_and_removes_only_without_a_teacher(): void
    {
        $kid = $this->child();
        $parent = $this->parentOf($kid);
        $entry = $this->missed($kid, 'cat', 'cap');
        $base = "/api/parent/children/{$kid->id}";

        $this->api($parent)->getJson("{$base}/card")->assertOk()->assertJsonPath('words', 1);
        $this->api($parent)->getJson("{$base}/words")->assertOk()
            ->assertJsonPath('canRemove', true)->assertJsonPath('items.0.word', 'cat')->assertJsonPath('items.0.heard', 'cap');

        $this->api($parent)->postJson("{$base}/words/{$entry->id}/remove")->assertOk()
            ->assertJsonPath('removed.0.word', 'cat')->assertJsonCount(0, 'items');
        $this->api($parent)->postJson("{$base}/words/{$entry->id}/restore")->assertOk()->assertJsonCount(1, 'items');

        [, $class] = $this->teacherWithClass();
        $kid->forceFill(['class_id' => $class->id])->save();
        $this->api($parent)->getJson("{$base}/words")->assertOk()->assertJsonPath('canRemove', false)->assertJsonCount(0, 'removed');
        $this->api($parent)->postJson("{$base}/words/{$entry->id}/remove")->assertForbidden();
        $this->assertNull($entry->fresh()->removed_at);
    }

    public function test_a_stranger_parent_cannot_see_a_childs_words_on_the_phone(): void
    {
        $kid = $this->child();
        $this->missed($kid, 'cat', 'cap');
        $stranger = $this->parentOf($this->child());

        $this->api($stranger)->getJson("/api/parent/children/{$kid->id}/words")->assertNotFound();
    }
}
