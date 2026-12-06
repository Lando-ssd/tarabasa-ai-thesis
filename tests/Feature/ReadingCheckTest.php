<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\Learner;
use App\Models\ReadingCheck;
use App\Models\ReadingSession;
use App\Services\LearnerDiagnosticService;
use App\Support\DiagnosticPlacement;
use App\Support\LearnerCode;
use App\Support\ReadingLevel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * The first reading check, end to end (the panel's revision, December 2026): ten letters, ten words, then the Grade 1, 2 and 3
 * stories with five questions each, scored the way Phil-IRI does it. The speech service is faked with what it really returns
 * (a word by word list); everything else is the real check.
 */
class ReadingCheckTest extends TestCase
{
    use RefreshDatabase;

    private int $seq = 0;

    private ?Activity $shown = null;

    private int $missed = 0;

    private string $miss = 'deletion';

    private bool $silent = false;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'services.reading_ai.url' => 'https://reading.test',
            'services.reading_ai.ready_wait' => 0,
            // Nothing in this file may reach a real service.
            'services.adaptive_recommender.url' => null,
            'services.adaptive_recommender.key' => null,
            'services.activity_ai.url' => null,
        ]);

        // One fake for the whole test (Http::fake keeps the FIRST answer for a URL): it answers for whatever item is on screen.
        Http::fake(['reading.test/analyze' => fn () => Http::response($this->silent ? $this->nothingHeard() : $this->heard($this->shown, $this->missed, $this->miss))]);
    }

    private function learner(string $grade = 'Grade 1'): Learner
    {
        $n = ++$this->seq;

        return Learner::create([
            'learner_code' => LearnerCode::generate(), 'first_name' => "Kid{$n}", 'last_name' => 'Cruz', 'grade_level' => $grade,
            'pin' => '1234', 'avatar_id' => 'A', 'mastery_level' => null,
        ]);
    }

    /** What Reading-api returns for an item when the last `$missed` of its words were not read right. */
    private function heard(Activity $a, int $missed, string $miss): array
    {
        $words = preg_split('/\s+/', trim((string) $a->reference_text), -1, PREG_SPLIT_NO_EMPTY);
        $right = max(0, count($words) - $missed);
        $feedback = [];
        $stamps = [];

        foreach ($words as $i => $w) {
            if ($i < $right) {
                $feedback[] = ['reference' => $w, 'spoken' => $w, 'status' => 'correct'];
            } elseif ($miss === 'deletion') {
                $feedback[] = ['reference' => $w, 'spoken' => null, 'status' => 'deletion'];

                continue;
            } else {
                $feedback[] = ['reference' => $w, 'spoken' => 'zzz', 'status' => 'substitution'];
            }
            $stamps[] = ['word' => $feedback[count($feedback) - 1]['spoken'], 'start' => $i * 0.5, 'end' => $i * 0.5 + 0.4, 'confidence' => 0.95];
        }

        $count = fn (string $s) => count(array_filter($feedback, fn ($f) => $f['status'] === $s));

        return [
            'accuracy' => [
                'accuracy_score' => round($right / max(1, count($words)) * 100, 2), 'spoken_word_count' => count($stamps),
                'word_feedback' => $feedback,
                'substitutions' => $count('substitution'), 'deletions' => $count('deletion'), 'insertions' => 0,
            ],
            'speed' => ['wcpm' => 90, 'speed_score' => 70],
            'prosody' => ['prosody_score' => 60],
            'word_timestamps' => $stamps,
        ];
    }

    private function nothingHeard(): array
    {
        return ['accuracy' => ['accuracy_score' => 0, 'spoken_word_count' => 0, 'word_feedback' => []], 'speed' => [], 'prosody' => [], 'word_timestamps' => []];
    }

    private function state(Learner $kid): ?array
    {
        return app(LearnerDiagnosticService::class)->diagnosticState($kid);
    }

    /** The item the child is on now (the check is started the way the page does it when the child presses "I'm ready"). */
    private function current(Learner $kid): Activity
    {
        $service = app(LearnerDiagnosticService::class);

        return Activity::findOrFail($service->currentActivityId($service->ensureBundleGenerated($kid)));
    }

    /**
     * The child reads the item on screen and sends the recording. `$missed` words (from the end) were not read right; a story's
     * questions are answered, the first `$questionsRight` of them correctly.
     */
    private function read(Learner $kid, int $missed = 0, int $questionsRight = 5, string $miss = 'deletion')
    {
        $this->shown = $this->current($kid);
        $this->missed = $missed;
        $this->miss = $miss;

        $data = ['audio' => UploadedFile::fake()->create('r.webm', 30, 'audio/webm')];
        foreach ($this->shown->follow_up_questions ?: [] as $i => $q) {
            $data['answers'][$i] = $i < $questionsRight
                ? $q['answer']
                : collect($q['choices'])->first(fn ($c) => $c !== $q['answer']);
        }

        $this->app['auth']->forgetGuards();

        return $this->actingAs($kid, 'learner')->post(route('learner.diagnostic.record'), $data);
    }

    // ------------------------------------------------------------- letters and words

    public function test_fewer_than_seven_letters_end_the_check_as_a_non_reader_on_letter_explorer(): void
    {
        $kid = $this->learner('Grade 2');

        $this->read($kid, missed: 4)->assertOk()->assertViewIs('learner.diagnostic-results');

        $kid->refresh();
        $this->assertSame('Beginning', $kid->mastery_level);
        $this->assertSame(0, $kid->reading_rung);
        $this->assertSame('non', ReadingLevel::band($kid), 'a child who did not get past the letters is a Non-reader');
        $this->assertSame('Letter Explorer', ReadingLevel::stepName($kid));
        $this->assertNull($this->state($kid), 'the check is over');
        $this->assertTrue(app(LearnerDiagnosticService::class)->hasGenuinelyCompletedDiagnostic($kid));

        $record = ReadingCheck::latestFor($kid);
        $this->assertSame(6, $record->letters_correct);
        $this->assertSame(10, $record->letters_total);
        $this->assertNull($record->words_correct);
        $this->assertSame([], $record->stories);
        $this->assertSame('non', $record->band);
        $this->assertSame(0, $record->start_rung);
        $this->assertSame('web', $record->channel);
        $this->assertNotNull($record->finished_at);

        $this->assertSame(1, ReadingSession::where('learner_id', $kid->id)->where('session_type', 'Diagnostic')->count());
    }

    public function test_seven_letters_go_on_to_the_words_and_fewer_than_seven_words_end_it_on_word_builder(): void
    {
        $kid = $this->learner();

        $this->read($kid, missed: 3)->assertOk()->assertViewIs('learner.diagnostic-encourage');
        $state = $this->state($kid);
        $this->assertSame(1, $state['index']);
        $this->assertSame('words', $state['steps'][1]['part']);
        $this->assertSame(0, ReadingSession::count(), 'nothing is saved to the child\'s readings until the check ends');

        $this->read($kid, missed: 4)->assertOk()->assertViewIs('learner.diagnostic-results');

        $kid->refresh();
        $this->assertSame(1, $kid->reading_rung);
        $this->assertSame('non', ReadingLevel::band($kid));
        $this->assertSame('Word Builder', ReadingLevel::stepName($kid));

        $record = ReadingCheck::latestFor($kid);
        $this->assertSame([7, 10, 6, 10], [$record->letters_correct, $record->letters_total, $record->words_correct, $record->words_total]);
        $this->assertSame(2, ReadingSession::where('learner_id', $kid->id)->count());
    }

    // ------------------------------------------------------------- the stories

    public function test_a_child_who_reads_every_story_well_ends_on_story_reader_at_the_level_of_their_own_grade(): void
    {
        $kid = $this->learner('Grade 2');

        $this->read($kid)->assertViewIs('learner.diagnostic-encourage');   // letters
        $this->read($kid)->assertViewIs('learner.diagnostic-encourage');   // words
        $this->read($kid)->assertViewIs('learner.diagnostic-encourage');   // Grade 1 story
        $this->read($kid)->assertViewIs('learner.diagnostic-encourage');   // Grade 2 story
        $this->read($kid)->assertViewIs('learner.diagnostic-results');     // Grade 3 story: the last one ends the check

        $kid->refresh();
        $this->assertSame(6, $kid->reading_rung);
        $this->assertSame('Proficient', $kid->mastery_level);
        $this->assertSame('independent', $kid->reading_band, 'the level is the one on the story of the child\'s own grade (Grade 2)');
        $this->assertSame(6, $kid->reading_band_rung);

        $record = ReadingCheck::latestFor($kid);
        $this->assertCount(3, $record->stories);
        foreach ($record->stories as $i => $story) {
            $this->assertSame($i + 1, $story['grade']);
            $this->assertEquals(100.0, $story['wordScore']);
            $this->assertEquals(100.0, $story['comprehension']);
            $this->assertSame('independent', $story['profile']);
            $this->assertSame(5, $story['questions']['total']);
            $this->assertGreaterThan(0, $story['speed'], 'the speed is worked out from the seconds the reading took');
        }

        // Letters, words and three stories are five readings, each with the word by word list for the teacher.
        $sessions = ReadingSession::where('learner_id', $kid->id)->get();
        $this->assertCount(5, $sessions);
        $this->assertSame(['Diagnostic'], $sessions->pluck('session_type')->unique()->all());
        $this->assertFalse($sessions->contains(fn ($s) => empty($s->word_feedback)));

        // Every reading was scored against that item's own curriculum code, never asking the generator.
        $this->assertCount(5, Http::recorded());
        Http::recorded()->each(fn ($pair) => $this->assertStringContainsString('name="competency_code"', $pair[0]->body()));
    }

    public function test_frustration_on_a_story_ends_the_check_and_practice_starts_on_the_hardest_story_without_it(): void
    {
        $kid = $this->learner('Grade 2');

        $this->read($kid);                                  // letters
        $this->read($kid);                                  // words
        $this->read($kid)->assertViewIs('learner.diagnostic-encourage');                   // Grade 1 story, all right
        $this->read($kid, missed: 12, miss: 'substitution')->assertViewIs('learner.diagnostic-results');   // Grade 2 story, many mistakes

        $kid->refresh();
        $this->assertSame(4, $kid->reading_rung, 'the Grade 1 story was the hardest one without Frustration');
        $this->assertSame('frustration', $kid->reading_band, 'the level on the Grade 2 story, the child\'s own grade');
        $this->assertSame(DiagnosticPlacement::masteryOf(DiagnosticPlacement::ladder()[4]), $kid->mastery_level);

        $record = ReadingCheck::latestFor($kid);
        $this->assertCount(2, $record->stories, 'the check stopped, so the Grade 3 story was never given');
        $this->assertSame('independent', $record->stories[0]['profile']);
        $this->assertSame('frustration', $record->stories[1]['profile']);
        $this->assertLessThan(90, $record->stories[1]['wordScore']);
        $this->assertSame(12, $record->stories[1]['miscues']['substitution']);

        $flagged = ReadingSession::where('learner_id', $kid->id)->where('flagged_needs_attention', true)->count();
        $this->assertSame(1, $flagged, 'only the Frustration story needs the teacher\'s attention');
    }

    public function test_comprehension_can_pull_a_story_down_because_the_lower_of_the_two_wins(): void
    {
        $kid = $this->learner('Grade 1');

        $this->read($kid);   // letters
        $this->read($kid);   // words
        // Every word right, but only 2 of 5 questions: 40 percent comprehension is below Instructional (59).
        $this->read($kid, questionsRight: 2)->assertViewIs('learner.diagnostic-results');

        $kid->refresh();
        $record = ReadingCheck::latestFor($kid);
        $this->assertSame('independent', $record->stories[0]['wordBand']);
        $this->assertSame('frustration', $record->stories[0]['comprehensionBand']);
        $this->assertSame('frustration', $record->stories[0]['profile']);
        $this->assertSame('frustration', $kid->reading_band);
        $this->assertSame(2, $kid->reading_rung, 'even the Grade 1 story was Frustration: practice starts on short sentences');
    }

    public function test_three_of_five_questions_is_still_instructional_and_the_check_goes_on(): void
    {
        $kid = $this->learner('Grade 3');

        $this->read($kid);   // letters
        $this->read($kid);   // words
        $this->read($kid, questionsRight: 3)->assertViewIs('learner.diagnostic-encourage');

        $state = $this->state($kid);
        $this->assertSame(3, $state['index']);
        $this->assertSame('instructional', $state['results'][2]['profile']);
        $this->assertEquals(60.0, $state['results'][2]['comprehension']);
    }

    public function test_one_or_two_missed_words_in_a_story_are_instructional_not_independent(): void
    {
        $kid = $this->learner('Grade 1');

        $this->read($kid);
        $this->read($kid);
        // 2 words of about 30 is under 97 and over 90: Instructional on word reading.
        $this->read($kid, missed: 2, miss: 'substitution');

        $state = $this->state($kid);
        $this->assertSame('instructional', $state['results'][2]['wordBand']);
        $this->assertSame(2, $state['results'][2]['miscues']['substitution']);
    }

    // ------------------------------------------------------------- the phone

    public function test_the_phone_is_given_the_questions_and_never_the_answers(): void
    {
        $kid = $this->learner();
        $token = $kid->createToken('t')->plainTextToken;
        $service = app(LearnerDiagnosticService::class);

        $state = $service->ensureBundleGenerated($kid);
        $state['index'] = 2;   // the Grade 1 story
        Cache::put("diagnostic_state:{$kid->id}", $state, now()->addHour());

        $this->app['auth']->forgetGuards();
        $r = $this->withToken($token)->getJson('/api/learner/diagnostic/passage')->assertOk()
            ->assertJsonPath('activity.part', 'story')->assertJsonPath('passageNumber', 3)->assertJsonPath('maxPassages', 5);

        $this->assertCount(5, $r->json('activity.questions'));
        foreach ($r->json('activity.questions') as $q) {
            $this->assertSame(['question', 'kind', 'choices'], array_keys($q));
        }
        $this->assertStringNotContainsString('"answer"', $r->getContent());
    }

    public function test_a_phone_app_that_cannot_ask_the_questions_is_judged_on_word_reading_alone(): void
    {
        $kid = $this->learner();
        $token = $kid->createToken('t')->plainTextToken;
        $service = app(LearnerDiagnosticService::class);

        $state = $service->ensureBundleGenerated($kid);
        $state['index'] = 2;
        Cache::put("diagnostic_state:{$kid->id}", $state, now()->addHour());
        $this->shown = Activity::find($service->currentActivityId($state));
        $this->missed = 0;

        $this->app['auth']->forgetGuards();
        $this->withToken($token)->post('/api/learner/diagnostic/record', ['audio' => UploadedFile::fake()->create('r.webm', 30, 'audio/webm')], ['Accept' => 'application/json'])
            ->assertOk()->assertJsonPath('status', 'continue');

        $result = $this->state($kid)['results'][0];
        $this->assertNull($result['questions'], 'the record says the questions were not asked');
        $this->assertNull($result['comprehension']);
        $this->assertSame('independent', $result['profile'], 'the word reading alone');
        $this->assertSame('phone', $result['channel']);
    }

    // ------------------------------------------------------------- when the recording cannot be used

    public function test_a_recording_with_nothing_heard_asks_again_and_the_third_keeps_the_place(): void
    {
        $kid = $this->learner();
        $this->silent = true;
        $this->shown = $this->current($kid);
        $send = fn () => $this->actingAs($kid, 'learner')->post(route('learner.diagnostic.record'), ['audio' => UploadedFile::fake()->create('r.webm', 30, 'audio/webm')]);

        $send()->assertOk()->assertViewIs('learner.reading-unclear')->assertViewHas('final', false);
        $send()->assertOk()->assertViewHas('final', false);
        $send()->assertOk()->assertViewHas('final', true);

        $state = $this->state($kid);
        $this->assertNotNull($state, 'the check is kept: the child comes back to the same item later');
        $this->assertSame(0, $state['index']);
        $this->assertSame([], $state['results']);
        $this->assertSame(0, ReadingSession::count());
    }

    public function test_what_a_parent_said_when_adding_the_child_changes_nothing_in_the_check(): void
    {
        // A child placed nowhere: the level is null until their own check, whatever was written at sign up.
        $kid = $this->learner('Grade 3');
        $kid->update(['reading_stage' => 'independent', 'placement_answers' => ['q1' => 'yes', 'q2' => 'yes', 'q3' => 'yes']]);

        $this->assertNull($kid->mastery_level);
        $this->assertSame('letters', $this->current($kid)->check_rung, 'a Grade 3 child described as an independent reader still starts on the letters');
        $this->assertSame(['letters', 'words', 'story', 'story', 'story'], array_column($this->state($kid)['steps'], 'part'));
    }
}
