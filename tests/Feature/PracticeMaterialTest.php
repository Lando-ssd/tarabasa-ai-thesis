<?php

namespace Tests\Feature;

use App\Models\Learner;
use App\Models\PracticeItem;
use App\Models\PracticeItemHide;
use App\Models\PracticeTopic;
use App\Models\SchoolClass;
use App\Models\Teacher;
use App\Models\User;
use App\Services\PracticeGameService;
use App\Services\PracticeMaterial;
use App\Support\KnownWords;
use App\Support\LearnerCode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

/**
 * Practice material in the database (the panel's comment: practice material should not be hard coded). The starter set came from the old
 * lists; a Teacher adds words and sentences of their own for their class and hides starter ones; the Admin edits the starter set and keeps
 * the topics, each with a record of the expert it was chosen with. A game reads all of it through PracticeMaterial.
 */
class PracticeMaterialTest extends TestCase
{
    use RefreshDatabase;

    private int $seq = 0;

    private function teacher(): Teacher
    {
        $n = ++$this->seq;
        $user = User::create(['first_name' => 'Ana', 'last_name' => "Reyes{$n}", 'email' => "pm{$n}@example.com", 'password' => 'Passw0rd!', 'user_type' => 'Teacher']);
        $user->forceFill(['email_verified_at' => now()])->save();

        return Teacher::create(['user_id' => $user->id, 'school_name' => 'Rizal ES', 'employee_id' => "PM{$n}", 'status' => 'Active', 'free_generation_credits_remaining' => 2]);
    }

    private function classOf(Teacher $teacher): SchoolClass
    {
        return SchoolClass::create(['teacher_id' => $teacher->id, 'name' => 'Sampaguita', 'grade_level' => 'Grade 1', 'section' => 'Sampaguita', 'school_year' => SchoolClass::currentSchoolYear()]);
    }

    private function child(?SchoolClass $class = null, array $interests = []): Learner
    {
        return Learner::create([
            'learner_code' => LearnerCode::generate(), 'class_id' => $class?->id, 'first_name' => 'Ana', 'last_name' => 'Cruz', 'grade_level' => 'Grade 1',
            'pin' => '1234', 'avatar_id' => 'A', 'mastery_level' => 'Developing', 'points' => 0, 'streak' => 0, 'reading_rung' => 2, 'interests' => $interests,
        ]);
    }

    private function material(): PracticeMaterial
    {
        return app(PracticeMaterial::class);
    }

    private function refusal(callable $do): string
    {
        try {
            $do();
        } catch (ValidationException $e) {
            return collect($e->errors())->flatten()->first();
        }
        $this->fail('Expected the action to be refused.');
    }

    // ------------------------------------------------------------- what the migration moved in

    public function test_the_old_lists_are_in_the_database_as_the_starter_set(): void
    {
        $this->assertSame(60, PracticeItem::starter()->ofKind('word')->count());
        $this->assertSame(43, PracticeItem::starter()->ofKind('sentence')->count());
        foreach ([1, 2, 3] as $level) {
            $this->assertSame(20, PracticeItem::starter()->ofKind('word')->where('level', $level)->count());
        }
        $this->assertSame([16, 15, 12], array_map(fn ($l) => PracticeItem::starter()->ofKind('sentence')->where('level', $l)->count(), [1, 2, 3]));
    }

    public function test_the_five_topics_a_parent_could_tick_are_kept_with_the_same_keys_and_start_as_the_teams_draft(): void
    {
        $this->assertSame(['animals' => 'Animals', 'food' => 'Food', 'family' => 'Family', 'vehicles' => 'Vehicles', 'nature' => 'Nature'], PracticeTopic::options());
        $this->assertSame(['draft'], PracticeTopic::pluck('status')->unique()->values()->all());
        $this->assertSame("The team's draft", PracticeTopic::where('key', 'animals')->first()->statusLine());
    }

    public function test_every_starter_word_has_the_level_its_length_gives_it(): void
    {
        foreach (PracticeItem::starter()->ofKind('word')->get() as $item) {
            $this->assertSame(\App\Support\PracticeRules::wordLevel($item->text), (int) $item->level, $item->text);
        }
    }

    // ------------------------------------------------------------- a teacher's own words and sentences

    public function test_a_teacher_adds_a_word_with_its_level_and_topic(): void
    {
        $teacher = $this->teacher();

        $item = $this->material()->addWord($teacher, 'Farm', 'animals');

        $this->assertSame('farm', $item->text);
        $this->assertSame(2, (int) $item->level);
        $this->assertSame('animals', $item->topic_key);
        $this->assertSame($teacher->id, $item->teacher_id);
    }

    public function test_a_word_that_breaks_a_rule_is_refused_in_plain_words(): void
    {
        $teacher = $this->teacher();

        $this->assertStringContainsString('letters only', $this->refusal(fn () => $this->material()->addWord($teacher, 'ab3')));
        $this->assertSame('Too short. Games use words of 3 letters or more.', $this->refusal(fn () => $this->material()->addWord($teacher, 'go')));
        $this->assertSame('Pick a topic from the list.', $this->refusal(fn () => $this->material()->addWord($teacher, 'farm', 'weather')));
        $this->assertSame(0, PracticeItem::ownedBy($teacher->id)->count());
    }

    public function test_a_word_already_in_the_starter_set_or_the_teachers_own_list_is_refused(): void
    {
        $teacher = $this->teacher();

        $this->assertSame('This word is already in the list.', $this->refusal(fn () => $this->material()->addWord($teacher, 'cat')));
        $this->material()->addWord($teacher, 'farm');
        $this->assertSame('This word is already in the list.', $this->refusal(fn () => $this->material()->addWord($teacher, 'FARM')));
    }

    public function test_two_teachers_may_each_add_the_same_word(): void
    {
        $this->material()->addWord($this->teacher(), 'farm');
        $this->material()->addWord($this->teacher(), 'farm');

        $this->assertSame(2, PracticeItem::where('text', 'farm')->count());
    }

    public function test_a_hidden_starter_word_says_how_to_bring_it_back(): void
    {
        $teacher = $this->teacher();
        $cat = PracticeItem::starter()->where('text', 'cat')->first();
        $this->material()->hide($teacher, $cat);

        $this->assertSame('This is a starter word you hid. Press it to bring it back.', $this->refusal(fn () => $this->material()->addWord($teacher, 'cat')));
    }

    public function test_a_teacher_adds_a_sentence_and_a_repeat_is_refused_even_without_the_end_mark(): void
    {
        $teacher = $this->teacher();

        $item = $this->material()->addSentence($teacher, 'the cow eats grass');

        $this->assertSame('The cow eats grass.', $item->text);
        $this->assertSame(1, (int) $item->level);
        $this->assertSame('This sentence is already in the list.', $this->refusal(fn () => $this->material()->addSentence($teacher, 'The cow eats grass')));
        $this->assertSame('This sentence is already in the list.', $this->refusal(fn () => $this->material()->addSentence($teacher, 'the cat sat')));
        $this->assertStringContainsString('Numbers', $this->refusal(fn () => $this->material()->addSentence($teacher, 'I have 3 hens')));
    }

    public function test_a_teacher_cannot_keep_more_than_the_limit(): void
    {
        config(['practice_material.teacher_limits.word' => 2]);
        $teacher = $this->teacher();
        $this->material()->addWord($teacher, 'farm');
        $this->material()->addWord($teacher, 'barn');

        $this->assertSame('You have 2 of your own words. Remove one to add another.', $this->refusal(fn () => $this->material()->addWord($teacher, 'goat')));
    }

    public function test_a_teacher_removes_only_their_own_items(): void
    {
        $mine = $this->teacher();
        $other = $this->teacher();
        $word = $this->material()->addWord($mine, 'farm');

        try {
            $this->material()->remove($other, $word);
            $this->fail('Another teacher must not remove it.');
        } catch (HttpException $e) {
            $this->assertSame(404, $e->getStatusCode());
        }
        $this->assertTrue(PracticeItem::whereKey($word->id)->exists());

        $this->material()->remove($mine, $word);
        $this->assertFalse(PracticeItem::whereKey($word->id)->exists());
    }

    public function test_a_teacher_cannot_delete_a_starter_item(): void
    {
        $cat = PracticeItem::starter()->where('text', 'cat')->first();

        $this->expectException(HttpException::class);
        $this->material()->remove($this->teacher(), $cat);
    }

    // ------------------------------------------------------------- hiding a starter item

    public function test_a_teacher_hides_and_brings_back_a_starter_word_for_their_class_only(): void
    {
        $teacher = $this->teacher();
        $other = $this->teacher();
        $cat = PracticeItem::starter()->where('text', 'cat')->first();

        $this->material()->hide($teacher, $cat);

        $this->assertTrue(PracticeItem::whereKey($cat->id)->exists());
        $mine = $this->material()->poolsFor($this->child($this->classOf($teacher)))['words'][1]['starter'];
        $theirs = $this->material()->poolsFor($this->child($this->classOf($other)))['words'][1]['starter'];
        $this->assertNotContains('cat', $mine);
        $this->assertContains('cat', $theirs);

        $this->material()->unhide($teacher, $cat);
        $this->assertContains('cat', $this->material()->poolsFor($this->child($this->classOf($teacher)))['words'][1]['starter']);
    }

    public function test_hiding_twice_does_nothing_more(): void
    {
        $teacher = $this->teacher();
        $cat = PracticeItem::starter()->where('text', 'cat')->first();

        $this->material()->hide($teacher, $cat);
        $this->material()->hide($teacher, $cat);

        $this->assertSame(1, PracticeItemHide::count());
    }

    public function test_a_teacher_cannot_hide_a_level_below_the_starter_minimum(): void
    {
        $teacher = $this->teacher();
        $words = PracticeItem::starter()->ofKind('word')->where('level', 1)->orderBy('id')->get();

        foreach ($words->take(5) as $word) {
            $this->material()->hide($teacher, $word);
        }

        $this->assertSame('Keep at least 15 starter words in each level, so every game has enough to use.', $this->refusal(fn () => $this->material()->hide($teacher, $words[5])));
        $this->assertSame(5, PracticeItemHide::count());
    }

    public function test_a_teachers_own_item_cannot_be_hidden(): void
    {
        $teacher = $this->teacher();
        $own = $this->material()->addWord($teacher, 'farm');

        $this->expectException(HttpException::class);
        $this->material()->hide($teacher, $own);
    }

    // ------------------------------------------------------------- what a child's games can draw from

    public function test_a_child_gets_their_own_teachers_words_and_no_one_elses(): void
    {
        $teacher = $this->teacher();
        $other = $this->teacher();
        $this->material()->addWord($teacher, 'farm');
        $this->material()->addSentence($teacher, 'The cow eats grass');
        $this->material()->addWord($other, 'goat');

        $pools = $this->material()->poolsFor($this->child($this->classOf($teacher)));

        $this->assertSame(['farm'], $pools['words'][2]['class']);
        $this->assertSame([], $pools['words'][2]['topic']);
        $this->assertSame(['The cow eats grass.'], $pools['sentences'][1]['class']);
        $this->assertNotContains('goat', array_merge(...array_column($pools['words'], 'class')));
        $this->assertCount(20, $pools['words'][1]['starter']);
    }

    public function test_a_child_with_no_class_gets_only_the_starter_set(): void
    {
        $this->material()->addWord($this->teacher(), 'farm');

        $pools = $this->material()->poolsFor($this->child(null));

        $this->assertSame([], $pools['words'][2]['class']);
        $this->assertCount(20, $pools['words'][2]['starter']);
    }

    public function test_the_topic_words_follow_the_topics_the_childs_parent_ticked(): void
    {
        $teacher = $this->teacher();
        $this->material()->addWord($teacher, 'cow', 'animals');
        $this->material()->addWord($teacher, 'rice', 'food');

        $pools = $this->material()->poolsFor($this->child($this->classOf($teacher), ['animals']));

        $this->assertContains('cat', $pools['words'][1]['topic']);
        $this->assertContains('cow', $pools['words'][1]['topic']);
        $this->assertNotContains('milk', $pools['words'][2]['topic']);
        $this->assertNotContains('rice', $pools['words'][2]['topic']);
    }

    public function test_a_child_who_likes_nothing_in_particular_has_no_topic_words(): void
    {
        $pools = $this->material()->poolsFor($this->child(null, []));

        $this->assertSame([[], [], []], array_values(array_map(fn ($l) => $l['topic'], $pools['words'])));
    }

    public function test_the_games_receive_class_words_and_topic_words_in_their_own_lists_and_in_the_fallback_for_an_older_phone(): void
    {
        $teacher = $this->teacher();
        $this->material()->addWord($teacher, 'farm', 'animals');
        $this->material()->hide($teacher, PracticeItem::starter()->where('text', 'frog')->first());
        $kid = $this->child($this->classOf($teacher), ['animals']);

        $level2 = app(PracticeGameService::class)->wordLevels($kid)[2];

        $this->assertSame(['farm'], $level2['classWords']);
        $this->assertContains('farm', $level2['topicWords']);
        $this->assertContains('fish', $level2['topicWords']);
        $this->assertNotContains('frog', $level2['topicWords']);
        $this->assertNotContains('frog', $level2['fallback']);
        $this->assertContains('farm', $level2['fallback']);
        $this->assertContains('milk', $level2['fallback']);
        $this->assertSame(array_values(array_unique($level2['fallback'])), $level2['fallback']);
    }

    public function test_sentence_stars_receives_the_class_sentences(): void
    {
        $teacher = $this->teacher();
        $this->material()->addSentence($teacher, 'The cow eats grass');
        $kid = $this->child($this->classOf($teacher));

        $level1 = app(PracticeGameService::class)->sentenceLevels($kid)[1];

        $this->assertSame(['The cow eats grass.'], $level1['classSentences']);
        $this->assertContains('The cow eats grass.', $level1['fallback']);
        $this->assertContains('The cat sat.', $level1['fallback']);
    }

    // ------------------------------------------------------------- topics of a word

    public function test_a_teacher_moves_their_own_word_to_a_topic_and_the_admin_moves_a_starter_word(): void
    {
        $teacher = $this->teacher();
        $own = $this->material()->addWord($teacher, 'farm');
        $cat = PracticeItem::starter()->where('text', 'hat')->first();

        $this->material()->setTopic($own, 'nature', $teacher);
        $this->material()->setTopic($cat, 'family');

        $this->assertSame('nature', $own->fresh()->topic_key);
        $this->assertSame('family', $cat->fresh()->topic_key);
        $this->material()->setTopic($cat, null);
        $this->assertNull($cat->fresh()->topic_key);
    }

    public function test_a_teacher_cannot_change_a_starter_word_or_another_teachers_word(): void
    {
        $teacher = $this->teacher();
        $cat = PracticeItem::starter()->where('text', 'cat')->first();
        $theirs = $this->material()->addWord($this->teacher(), 'farm');

        foreach ([$cat, $theirs] as $item) {
            try {
                $this->material()->setTopic($item, 'food', $teacher);
                $this->fail('Not allowed.');
            } catch (HttpException) {
                $this->assertNotSame('food', $item->fresh()->topic_key);
            }
        }
    }

    public function test_the_admin_cannot_change_a_teachers_own_word_through_the_starter_route(): void
    {
        $own = $this->material()->addWord($this->teacher(), 'farm');

        $this->expectException(HttpException::class);
        $this->material()->setTopic($own, 'food');
    }

    // ------------------------------------------------------------- the Admin's starter set

    public function test_the_admin_adds_a_starter_word_and_the_app_then_teaches_it(): void
    {
        $this->assertFalse(KnownWords::has('mango'));

        $item = $this->material()->addStarter('word', 'Mango', 'food');

        $this->assertNull($item->teacher_id);
        $this->assertSame(3, (int) $item->level);
        $this->assertTrue(KnownWords::has('mango'));
        $this->assertContains('mango', $this->material()->poolsFor($this->child(null))['words'][3]['starter']);
    }

    public function test_a_teachers_own_word_is_not_a_word_the_app_teaches(): void
    {
        $this->material()->addWord($this->teacher(), 'zebras');

        $this->assertFalse(KnownWords::has('zebras'));
    }

    public function test_the_admin_adds_a_starter_sentence(): void
    {
        $item = $this->material()->addStarter('sentence', 'We plant a little seed', null);

        $this->assertSame('We plant a little seed.', $item->text);
        $this->assertSame(2, (int) $item->level);
        $this->assertSame('This sentence is already in the list.', $this->refusal(fn () => $this->material()->addStarter('sentence', 'we plant a little seed.')));
    }

    public function test_the_admin_removes_a_starter_item_only_while_the_level_keeps_enough(): void
    {
        $extra = $this->material()->addStarter('word', 'wolf');
        $this->material()->removeStarter($extra);
        $this->assertFalse(PracticeItem::whereKey($extra->id)->exists());

        config(['practice_material.min_starter.word' => 20]);
        $cat = PracticeItem::starter()->where('text', 'cat')->first();
        $this->assertSame('A level keeps at least 20 starter words, so every game has enough to use.', $this->refusal(fn () => $this->material()->removeStarter($cat)));
    }

    public function test_removing_a_starter_item_also_drops_the_hides_of_it(): void
    {
        $teacher = $this->teacher();
        $word = $this->material()->addStarter('word', 'wolf');
        $this->material()->hide($teacher, $word);

        $this->material()->removeStarter($word);

        $this->assertSame(0, PracticeItemHide::count());
    }

    // ------------------------------------------------------------- topics and the expert

    public function test_a_new_topic_waits_for_an_expert(): void
    {
        $topic = $this->material()->addTopic('  weather ');

        $this->assertSame('weather', $topic->key);
        $this->assertSame('Weather', $topic->name);
        $this->assertSame('waiting', $topic->status);
        $this->assertSame('Waiting for the expert', $topic->statusLine());
        $this->assertArrayHasKey('weather', PracticeTopic::options());
    }

    public function test_a_topic_name_must_be_new_and_made_of_letters(): void
    {
        $this->assertSame('This topic is already in the list.', $this->refusal(fn () => $this->material()->addTopic('animals')));
        $this->assertStringContainsString('name of letters', $this->refusal(fn () => $this->material()->addTopic('Fun 123')));
        $this->assertStringContainsString('name of letters', $this->refusal(fn () => $this->material()->addTopic('')));
    }

    public function test_recording_the_expert_confirms_the_topic_with_their_name_role_and_date(): void
    {
        $topic = PracticeTopic::where('key', 'animals')->first();

        $this->material()->recordExpert($topic, 'Ma. Santos', 'Grade 1 teacher', '2026-12-10');

        $topic->refresh();
        $this->assertSame('confirmed', $topic->status);
        $this->assertSame('Confirmed with Ma. Santos, Grade 1 teacher, 10 Dec 2026', $topic->statusLine());
    }

    public function test_the_expert_record_is_refused_without_a_name_a_listed_role_or_a_real_past_date(): void
    {
        $topic = PracticeTopic::where('key', 'animals')->first();

        $this->assertStringContainsString("expert's name", $this->refusal(fn () => $this->material()->recordExpert($topic, ' ', 'Grade 1 teacher', '2026-12-10')));
        $this->assertStringContainsString("expert's name", $this->refusal(fn () => $this->material()->recordExpert($topic, '<b>x</b>', 'Grade 1 teacher', '2026-12-10')));
        $this->assertStringContainsString('role', $this->refusal(fn () => $this->material()->recordExpert($topic, 'Ma. Santos', 'Principal of the world', '2026-12-10')));
        $this->assertStringContainsString('Pick the date', $this->refusal(fn () => $this->material()->recordExpert($topic, 'Ma. Santos', 'Grade 1 teacher', '2026-13-40')));
        $this->assertStringContainsString('Pick the date', $this->refusal(fn () => $this->material()->recordExpert($topic, 'Ma. Santos', 'Grade 1 teacher', '')));
        $this->assertSame('The date cannot be in the future.', $this->refusal(fn () => $this->material()->recordExpert($topic, 'Ma. Santos', 'Grade 1 teacher', now()->addDays(3)->format('Y-m-d'))));
        $this->assertSame('draft', $topic->fresh()->status);
    }

    // ------------------------------------------------------------- what a teacher's screen shows

    public function test_the_teachers_view_marks_hidden_starter_items_and_their_own(): void
    {
        $teacher = $this->teacher();
        $this->material()->addWord($teacher, 'farm', 'animals');
        $this->material()->hide($teacher, PracticeItem::starter()->where('text', 'cat')->first());

        $view = $this->material()->forTeacher($teacher);

        $cat = collect($view['words'][1])->firstWhere('text', 'cat');
        $farm = collect($view['words'][2])->firstWhere('text', 'farm');
        $this->assertTrue($cat['hidden']);
        $this->assertFalse($cat['mine']);
        $this->assertTrue($farm['mine']);
        $this->assertSame('Animals', $farm['topicName']);
        $animals = collect($view['topics'])->firstWhere('key', 'animals');
        $this->assertContains('farm', array_column($animals['words'], 'text'));
        $this->assertNotContains('cat', array_column($animals['words'], 'text'));
        $this->assertSame(['words' => 1, 'sentences' => 0], $view['counts']);
    }
}
