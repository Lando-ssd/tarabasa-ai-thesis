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
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * A child cannot read a sentence of instructions. Every child screen shows one short word (highlighted), and the full
 * sentence is only behind the speaker button, which says it aloud.
 */
class ChildWordingTest extends TestCase
{
    use RefreshDatabase;

    private function child(bool $checked = true): Learner
    {
        $user = User::create(['first_name' => 'Ana', 'last_name' => 'Reyes', 'email' => 'cw@example.com', 'password' => 'Passw0rd!', 'user_type' => 'Teacher']);
        $teacher = Teacher::create(['user_id' => $user->id, 'school_name' => 'Rizal ES', 'employee_id' => 'CW1', 'status' => 'Active', 'grades_handled' => ['Grade 1']]);
        $class = SchoolClass::create(['teacher_id' => $teacher->id, 'name' => 'Sampaguita', 'grade_level' => 'Grade 1', 'section' => 'Sampaguita', 'school_year' => SchoolClass::currentSchoolYear()]);
        $kid = Learner::create([
            'learner_code' => LearnerCode::generate(), 'class_id' => $class->id, 'first_name' => 'Lia', 'last_name' => 'Cruz', 'grade_level' => 'Grade 1',
            'pin' => '2759', 'avatar_id' => 'A', 'mastery_level' => 'Developing', 'points' => 0, 'streak' => 0, 'reading_rung' => 3,
        ]);
        if ($checked) {
            ReadingSession::create(['learner_id' => $kid->id, 'activity_id' => app(DiagnosticBank::class)->idsByRung()['letters'][0], 'session_type' => 'Diagnostic', 'initiated_by' => 'Parent', 'accuracy_percent' => 80]);
        }
        $this->actingAs($kid, 'learner');

        return $kid;
    }

    private function activity(Learner $kid): Activity
    {
        $class = SchoolClass::findOrFail($kid->class_id);
        $activity = Activity::create([
            'created_by_teacher_id' => $class->teacher_id, 'grade_level' => 'Grade 1', 'competency' => 'fluency', 'competency_label' => 'Reading Fluency',
            'activity_type' => 'sentence_reading', 'difficulty_tier' => 'Easy', 'title' => 'My day', 'instructions' => 'Read.',
            'passage_text' => 'I see my mother.', 'reference_text' => 'I see my mother.', 'word_count' => 4, 'status' => 'Approved',
        ]);
        ActivityAssignment::create(['activity_id' => $activity->id, 'class_id' => $class->id, 'assigned_by_teacher_id' => $class->teacher_id]);

        return $activity;
    }

    /** The words a person can actually see: scripts, styles, comments and attributes are left out. */
    private function visible(TestResponse $page): string
    {
        $html = preg_replace(['#<script\b.*?</script>#is', '#<style\b.*?</style>#is', '#<!--.*?-->#s', '#<head\b.*?</head>#is'], ' ', $page->getContent());

        return trim(preg_replace('/\s+/', ' ', html_entity_decode(strip_tags($html), ENT_QUOTES)));
    }

    /** The sentence is not on the screen, but a speaker button says it. */
    private function assertSpokenNotShown(TestResponse $page, string $sentence): void
    {
        $this->assertStringNotContainsString($sentence, $this->visible($page), "still written on the screen: {$sentence}");
        $this->assertMatchesRegularExpression('/data-speak="[^"]*'.preg_quote(e($sentence), '/').'/', $page->getContent(), "no speaker says: {$sentence}");
    }

    private function assertCue(TestResponse $page, string $word): void
    {
        $this->assertStringContainsString('<span class="cue-mark">'.$word.'</span>', $page->getContent(), "no highlighted word: {$word}");
    }

    public function test_the_reading_screen_shows_one_word_for_what_to_do(): void
    {
        $activity = $this->activity($this->child());

        $real = $this->get(route('learner.activity.show', [$activity, 'stage' => 'real']))->assertOk();
        $this->assertCue($real, 'Read');
        $this->assertSpokenNotShown($real, 'Read the words below out loud, then tap the mic!');
        $this->assertStringNotContainsString('then read the words above', $this->visible($real));

        $listen = $this->get(route('learner.activity.show', $activity))->assertOk();
        $this->assertCue($listen, 'Listen');
        $this->assertSpokenNotShown($listen, 'Listen to Tara read it first.');
        $this->assertStringNotContainsString('shows each word as she says it', $this->visible($listen));
        $this->assertStringNotContainsString('Skip practice and read for real', $this->visible($listen));
    }

    public function test_the_first_check_shows_words_not_sentences(): void
    {
        $this->child(false);

        $intro = $this->get(route('learner.diagnostic.show'))->assertOk();
        $this->assertSpokenNotShown($intro, 'Tara the owl wants to hear you read!');

        $first = $this->get(route('learner.diagnostic.passage'))->assertOk();
        $this->assertCue($first, 'Say');
        $this->assertSpokenNotShown($first, 'Say the name of each letter.');
        $this->assertStringNotContainsString('Tap the mic, then say each letter', $this->visible($first));
    }

    public function test_the_dashboard_and_the_games_page_are_short(): void
    {
        $this->child();

        $home = $this->get(route('learner.dashboard'))->assertOk();
        $this->assertStringNotContainsString('Tara saw that', $this->visible($home));
        $this->assertStringNotContainsString('The Philippine curriculum teaches reading in this order', $this->visible($home));

        $games = $this->get(route('learner.games.index'))->assertOk();
        foreach (['Listen to the sounds in words. Tap the word that matches!', 'A balloon shows a word. Say the word out loud to pop it!',
            'Read a sentence out loud to catch a star. Catch three!'] as $sentence) {
            $this->assertSpokenNotShown($games, $sentence);
        }
        $this->assertStringNotContainsString('Games are practice.', $this->visible($games));
        $this->assertStringNotContainsString('Your reading path starts', $this->visible($games));
    }

    public function test_the_reading_path_banner_speaks_its_sentence(): void
    {
        $kid = $this->child();
        $kid->forceFill(['subdomain_states' => ['Phonics and Word Study' => ['proficiency' => 62.0, 'difficulty' => 'Easy']]])->save();

        $page = $this->get(route('learner.dashboard'))->assertOk();
        $this->assertStringContainsString('Sounding Out Words', $this->visible($page));
        $this->assertSpokenNotShown($page, 'Matching letters to their sounds and blending them into words.');
        // the curriculum basis stays for adults as its short code, and the path steps are one word each
        $seen = $this->visible($page);
        $this->assertStringContainsString('RL1CAT-III-1', $seen);
        $this->assertStringNotContainsString('speed, accuracy and expression', $seen);
        $this->assertStringNotContainsString('Say the sounds of letters', $seen);
    }

    public function test_the_streak_is_said_in_a_few_words(): void
    {
        $kid = $this->child();
        ReadingSession::create(['learner_id' => $kid->id, 'activity_id' => $this->activity($kid)->id, 'session_type' => 'Practice', 'initiated_by' => 'Teacher', 'accuracy_percent' => 90]);

        $seen = $this->visible($this->get(route('learner.dashboard'))->assertOk());
        $this->assertStringContainsString('1 day in a row!', $seen);
        $this->assertStringNotContainsString('Keep it going', $seen);
        $this->assertStringNotContainsString("You've read", $seen);
    }

    public function test_the_bookshelf_and_a_book_are_short(): void
    {
        $this->child();

        $shelf = $this->get(route('learner.bookshelf.index'))->assertOk();
        $this->assertSpokenNotShown($shelf, 'Open one and read it for fun. Tara can read it to you.');
        $this->assertStringNotContainsString('Finish a reading and it lands here', $this->visible($shelf));

        $book = $this->get(route('learner.library.show', 'the-red-hat'))->assertOk();
        $this->assertSpokenNotShown($book, 'Read it for fun. Nothing is saved.');
    }

    public function test_the_try_again_and_well_done_screens_are_short(): void
    {
        $kid = $this->child();
        $activity = $this->activity($kid);
        $page = fn (string $view, array $data) => TestResponse::fromBaseResponse(response(view($view, $data)->render()));

        $unclear = $page('learner.reading-unclear', ['final' => false, 'activity' => $activity]);
        $this->assertSpokenNotShown($unclear, 'Tap the mic and give it another go.');
        $this->assertStringContainsString('Try again', $this->visible($unclear));

        $help = $page('learner.reading-unclear', ['final' => true, 'activity' => $activity]);
        $this->assertSpokenNotShown($help, 'A grown up can help you try again later!');
        $this->assertStringContainsString('Ask a grown up', $this->visible($help));

        $practice = $page('learner.activity-practice-unclear', ['activity' => $activity]);
        $this->assertSpokenNotShown($practice, 'That try did not count.');

        $done = $page('learner.diagnostic-results', ['learner' => $kid, 'resultLabel' => 'Word Builder', 'newBadges' => []]);
        $this->assertSpokenNotShown($done, 'ready to start your first activity.');

        $between = $page('learner.diagnostic-encourage', ['message' => 'You know your letters! Now let us read some words.', 'passagesDone' => 1]);
        $this->assertSpokenNotShown($between, 'You know your letters! Now let us read some words.');
    }

    public function test_the_word_by_word_look_is_short(): void
    {
        $html = view('learner._reading-review', [
            'wordBreakdown' => [['text' => 'cat', 'status' => 'unsure', 'heard' => null], ['text' => 'sat', 'status' => 'correct', 'heard' => 'sat']],
            'wordPictures' => [], 'extraWordsSaid' => ['um'],
            'comprehension' => ['correctCount' => 1, 'totalCount' => 2, 'breakdown' => [['question' => 'Who sat?', 'isCorrect' => true, 'correctAnswer' => 'The cat']]],
        ])->render();
        $page = TestResponse::fromBaseResponse(response($html));

        $this->assertSpokenNotShown($page, 'Not sure words are not counted.');
        $this->assertStringNotContainsString("Here's how you read", $this->visible($page));
        $this->assertStringNotContainsString('which is not in this passage', $this->visible($page));
        $this->assertStringContainsString('1 of 2 right', $this->visible($page));
    }

    public function test_the_game_screens_are_short(): void
    {
        $this->child();
        foreach (['balloon-pop', 'word-train', 'sentence-stars', 'syllable-steps'] as $game) {
            $page = $this->get(route('learner.games.'.$game))->assertOk();
            $this->assertStringNotContainsString('There is no wrong answer here.', $this->visible($page), $game);
            $this->assertMatchesRegularExpression('/data-speak="[^"]*There is no wrong answer here\./', $page->getContent(), $game);
            $this->assertStringNotContainsString('Tara is not sure', $page->getContent(), $game);
            $this->assertStringNotContainsString('press the microphone again', $page->getContent(), $game);
        }

        $hunt = $this->get(route('learner.games.sound-hunt'))->assertOk();
        $this->assertSpokenNotShown($hunt, 'This game needs sound.');
        // A speaker cannot be heard when there is no sound, so the reason is also written for the grown up.
        $this->assertStringContainsString('No sound. Ask a grown up.', $this->visible($hunt));

        $words = $this->get(route('learner.my-words.index'))->assertOk();
        $this->assertStringNotContainsString('Read a story to find new words.', $this->visible($words));
    }

    public function test_the_story_picker_is_short(): void
    {
        $kid = $this->child();
        $this->activity($kid);
        $this->activity($kid); // two choices: with one, the child goes straight to reading it

        $picker = $this->get(route('learner.activity.find'))->assertOk();
        $this->assertSpokenNotShown($picker, 'Pick one and read it out loud!');
        $this->assertStringNotContainsString('Tara is cheering for you', $this->visible($picker));
        $this->assertStringNotContainsString('Assigned by your Teacher', $this->visible($picker));
    }

    public function test_the_sign_in_screen_is_short(): void
    {
        $login = $this->get(route('learner.login'))->assertOk();
        $this->assertSpokenNotShown($login, 'Scan your card, then type your secret PIN.');
        // the camera window the child opens from here
        $this->assertSpokenNotShown($login, 'Hold it so the square code is inside the frame.');
        $this->assertStringNotContainsString('to let TaraBasa use the camera', $this->visible($login));
        $this->assertStringNotContainsString('on the website or the app', $this->visible($login));
        $this->assertStringNotContainsString('Now type your secret PIN', $this->visible($login));
    }
}
