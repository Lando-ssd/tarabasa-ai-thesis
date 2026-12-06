<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\Learner;
use App\Models\ReadingSession;
use App\Services\DiagnosticBank;
use App\Services\LearnerDiagnosticService;
use App\Support\DiagnosticPlacement;
use App\Support\LearnerCode;
use App\Support\ReadingLevel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * The first-login reading check now comes from a curated, curriculum-coded bank, not from the
 * AI generator: fixed texts three per rung, no waiting, and the rung the child lands on is saved.
 */
class FirstCheckBankTest extends TestCase
{
    use RefreshDatabase;

    /** The words a rung's texts must have (the lengths the revision preview promised). */
    private const WORDS = [
        'phonics_easy' => [5, 7],
        'phonics_medium' => [8, 10],
        'phonics_hard' => [11, 14],
        'passage_easy' => [28, 36],
        'passage_medium' => [52, 66],
        'passage_hard' => [90, 105],
    ];

    private int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'services.reading_ai.url' => 'https://reading.test',
            // Nothing in this file may reach a real service.
            'services.adaptive_recommender.url' => null,
            'services.adaptive_recommender.key' => null,
            'services.activity_ai.url' => null,
        ]);
    }

    private function learner(array $o = []): Learner
    {
        $n = ++$this->seq;

        return Learner::create($o + [
            'learner_code' => LearnerCode::generate(), 'first_name' => "Kid{$n}", 'last_name' => 'Cruz', 'grade_level' => 'Grade 2',
            'pin' => '1234', 'avatar_id' => 'A', 'mastery_level' => null,
        ]);
    }

    // ------------------------------------------------------------- the bank itself

    public function test_every_rung_has_three_texts_of_the_right_length_and_a_real_curriculum_code(): void
    {
        $ladder = config('diagnostic.ladder');
        $this->assertSame(
            ['letters', 'phonics_easy', 'phonics_medium', 'phonics_hard', 'passage_easy', 'passage_medium', 'passage_hard'],
            array_keys($ladder)
        );
        $this->assertCount(3, config('diagnostic.letters.sets'));

        foreach (self::WORDS as $rung => [$min, $max]) {
            $items = config("diagnostic_bank.{$rung}.items");
            $this->assertCount(3, $items, "{$rung} needs three variants");

            foreach ($items as $item) {
                $words = Activity::countWords($item['text']);
                $this->assertGreaterThanOrEqual($min, $words, "{$item['title']} is too short for {$rung}");
                $this->assertLessThanOrEqual($max, $words, "{$item['title']} is too long for {$rung}");
                $this->assertNotSame('', trim($item['title']));
            }

            // Three different texts, so a retake or a second child does not read the same thing.
            $this->assertCount(3, array_unique(array_column($items, 'text')));
        }

        foreach ($ladder as $rung => $def) {
            $this->assertNotEmpty($def['codes'], "{$rung} names no curriculum code");
            foreach ($def['codes'] as $code => $text) {
                $this->assertMatchesRegularExpression('/^(RL1|EN2|EN3)[A-Z]+-[IVX]+-\d+$/', $code);
                $this->assertNotSame('', $text);
            }
            $this->assertContains($def['mastery'], ['Beginning', 'Developing', 'Proficient']);
        }
    }

    public function test_each_rung_is_one_of_the_texts_a_child_can_actually_read_aloud(): void
    {
        // No lists of digits or symbols, nothing that needs explaining before reading.
        foreach (self::WORDS as $rung => $range) {
            foreach (config("diagnostic_bank.{$rung}.items") as $item) {
                $this->assertDoesNotMatchRegularExpression('/[0-9@#%&*_=<>\\\\\/]/', $item['text'], $item['title']);
            }
        }
    }

    public function test_the_bank_makes_its_rows_once_and_describes_them_honestly(): void
    {
        $bank = app(DiagnosticBank::class);
        $first = $bank->idsByRung();
        $second = $bank->idsByRung();

        $this->assertSame($first, $second, 'a second look must find the same rows, not make more');
        // 21 rows of the ladder, plus the check's own ten letter sets (3) and ten word sets (3).
        $this->assertSame(27, Activity::where('purpose', 'diagnostic')->count());
        $this->assertSame(21, array_sum(array_map('count', array_diff_key($first, [DiagnosticBank::CHECK_KEY => 1]))));
        $this->assertCount(3, $first[DiagnosticBank::CHECK_KEY]['letters']);
        $this->assertCount(3, $first[DiagnosticBank::CHECK_KEY]['words']);

        $a = Activity::find($first['passage_medium'][0]);
        $this->assertSame('passage_medium', $a->check_rung);
        $this->assertSame('EN3CAT-I-1', $a->curriculum_code);
        $this->assertNull($a->created_by_teacher_id, 'a check item belongs to no teacher, so it never shows in a teacher list');
        $this->assertSame('Medium', $a->difficulty_tier);
        $this->assertSame(Activity::countWords($a->passage_text), $a->word_count);
        $this->assertSame('passage_medium', DiagnosticPlacement::rungOf($a));
        $this->assertStringContainsString('EN3CAT-I-2 Comprehend stories.', implode(' ', $a->target_skills));

        $letters = Activity::find($first['letters'][2]);
        $this->assertTrue($letters->isLetterCheck());
        $this->assertSame('h r e f l k', $letters->reference_text);
        $this->assertSame('EN2PWS-I-2', $letters->curriculum_code);
    }

    public function test_editing_a_text_makes_a_new_row_and_leaves_the_old_reading_history_alone(): void
    {
        $bank = app(DiagnosticBank::class);
        $before = $bank->idsByRung();

        $original = config('diagnostic_bank.phonics_easy.items');
        $edited = $original;
        $edited[0]['text'] = 'cat dog pig bus bed red';
        config(['diagnostic_bank.phonics_easy.items' => $edited]);

        $after = $bank->idsByRung();

        $this->assertNotSame($before['phonics_easy'][0], $after['phonics_easy'][0]);
        $this->assertSame(array_slice($before['phonics_easy'], 1), array_slice($after['phonics_easy'], 1));
        $this->assertNotNull(Activity::find($before['phonics_easy'][0]), 'the old row must stay, readings may point at it');
    }

    public function test_the_scorer_is_told_the_items_own_curriculum_code_without_asking_the_generator(): void
    {
        Http::fake();
        $ids = app(DiagnosticBank::class)->idsByRung();
        $resolver = app(\App\Services\MatatagAlignmentResolver::class);

        $word = Activity::find($ids['phonics_easy'][0]);
        $this->assertSame(
            ['grade' => 1, 'subdomain' => 'Phonics and Word Study', 'competency_code' => 'RL1PWS-I-5'],
            $resolver->contextFor($word)
        );
        $story = Activity::find($ids['passage_hard'][1]);
        $this->assertSame(['grade' => 3, 'subdomain' => 'Phonics and Word Study', 'competency_code' => 'EN3CAT-I-1'], $resolver->contextFor($story));
        $this->assertSame('EN3CAT-I-1', $resolver->cachedCodeFor($story));

        Http::assertNothingSent();
    }

    // ------------------------------------------------------------- the check itself

    public function test_starting_the_check_never_calls_the_generator_and_is_instant(): void
    {
        Http::fake();
        $kid = $this->learner();

        $state = app(LearnerDiagnosticService::class)->ensureBundleGenerated($kid);

        Http::assertNothingSent();
        // The same check for every child: ten letters, ten words, then a story of each grade, lowest first.
        $this->assertSame(['letters', 'words', 'story', 'story', 'story'], array_column($state['steps'], 'part'));
        $this->assertSame([1, 2, 3], array_values(array_filter(array_column($state['steps'], 'grade'))));
        $this->assertSame(0, $state['index']);
        $this->assertSame(0, ReadingSession::count(), 'nothing is saved until the check ends');

        $service = app(LearnerDiagnosticService::class);
        $letters = Activity::findOrFail($service->currentActivityId($state));
        $this->assertTrue($letters->isLetterCheck());
        $this->assertCount(10, explode(' ', $letters->reference_text));
        $words = Activity::findOrFail($state['steps'][1]['activity_id']);
        $this->assertCount(10, explode(' ', $words->reference_text));
        foreach ($state['steps'] as $step) {
            if ($step['part'] === 'story') {
                $story = Activity::findOrFail($step['activity_id']);
                $this->assertSame(['passage_easy', 'passage_medium', 'passage_hard'][$step['grade'] - 1], $story->check_rung);
                $this->assertCount(5, $story->follow_up_questions);
            }
        }

        // And through the page a child actually opens.
        $this->actingAs($this->learner(), 'learner')->get(route('learner.diagnostic.passage'))->assertOk()->assertSee('Say the name of each letter.');
        Http::assertNothingSent();
    }

    public function test_the_same_check_starts_for_a_child_of_any_grade_whatever_a_parent_said(): void
    {
        $service = app(LearnerDiagnosticService::class);
        $parts = [];
        foreach (['Grade 1', 'Grade 2', 'Grade 3'] as $grade) {
            $parts[] = array_column($service->ensureBundleGenerated($this->learner(['grade_level' => $grade]))['steps'], 'part');
        }

        $this->assertSame($parts[0], $parts[1]);
        $this->assertSame($parts[1], $parts[2]);
        $this->assertSame('letters', $parts[0][0], 'every child starts on the letters');
    }

    public function test_children_do_not_all_get_the_same_first_set(): void
    {
        $service = app(LearnerDiagnosticService::class);
        $firsts = [];
        foreach (range(1, 3) as $i) {
            $state = $service->ensureBundleGenerated($this->learner());
            $firsts[] = $state['steps'][0]['activity_id'];
        }

        $this->assertCount(3, array_unique($firsts), 'three children in a row each start on a different one of the three letter sets');
    }

    public function test_a_check_in_progress_is_kept_and_not_started_again(): void
    {
        $service = app(LearnerDiagnosticService::class);
        $kid = $this->learner();

        $first = $service->ensureBundleGenerated($kid);
        $again = $service->ensureBundleGenerated($kid);

        $this->assertSame($first, $again);
    }

    public function test_a_check_saved_by_an_older_version_is_started_again_and_its_recording_is_refused_not_lost_in_a_404(): void
    {
        $kid = $this->learner();
        $service = app(LearnerDiagnosticService::class);

        // What the staircase version left in the cache (before December 2026).
        \Illuminate\Support\Facades\Cache::put("diagnostic_state:{$kid->id}", [
            'version' => 2, 'rungs' => DiagnosticPlacement::ladder(), 'activity_ids' => [], 'current_tier' => 'passage_medium',
            'passages_done' => 1, 'level_before' => null, 'accuracy_history' => [], 'is_first_ever_reading' => true,
        ], now()->addHours(6));
        $this->assertSame(0, $service->currentActivityId($service->diagnosticState($kid)), 'an old state has no current item');

        // A recording sent for the old check answers "no check in progress", the same as when none was started.
        $this->actingAs($kid, 'learner');
        $this->post(route('learner.diagnostic.record'), ['audio' => UploadedFile::fake()->create('r.webm', 30, 'audio/webm')])->assertForbidden();
        $token = $kid->createToken('t')->plainTextToken;
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->post('/api/learner/diagnostic/record', ['audio' => UploadedFile::fake()->create('r.webm', 30, 'audio/webm')], ['Accept' => 'application/json'])->assertForbidden();

        // Opening the check page starts a fresh one.
        $this->app['auth']->forgetGuards();
        $this->actingAs($kid->fresh(), 'learner')->get(route('learner.diagnostic.passage'))->assertOk();
        $state = $service->diagnosticState($kid);
        $this->assertSame(3, $state['version']);
        $this->assertSame(0, $state['index']);
    }

    // ------------------------------------------------------------- what production looks like before this ships

    public function test_letter_rows_made_before_the_bank_are_reused_and_filled_in_not_duplicated(): void
    {
        // Exactly how the old code made them: no rung, no code, the old title.
        $old = collect(['A' => 's a t p i n', 'B' => 'm d o g c b'])->map(fn ($ref, $label) => Activity::create([
            'created_by_teacher_id' => null, 'purpose' => 'diagnostic', 'activity_type' => 'phonics', 'grade_level' => 'Grade 1',
            'variant_label' => $label, 'reference_text' => $ref, 'competency' => 'foundational_reading',
            'competency_label' => 'Foundational Reading', 'difficulty_tier' => 'Easy', 'bundle_title' => 'Letter Check',
            'title' => 'Letter Check '.$label, 'instructions' => 'Say the name of each letter.', 'passage_text' => strtoupper($ref),
            'word_count' => 6, 'status' => 'Draft',
        ]));

        $ids = app(DiagnosticBank::class)->idsByRung();

        $this->assertSame([$old['A']->id, $old['B']->id], array_slice($ids['letters'], 0, 2), 'the rows already in the database are the ones used');
        $this->assertCount(3, $ids['letters'], 'only the new third set was added');
        // The ladder's three sets, and the check's own three sets of ten (made from the same bundle title).
        $this->assertSame(6, Activity::where('purpose', 'diagnostic')->where('bundle_title', 'Letter Check')->count());
        $this->assertSame('letters', $old['A']->fresh()->check_rung);
        $this->assertSame('EN2PWS-I-2', $old['B']->fresh()->curriculum_code);
    }

    // ------------------------------------------------------------- the path step follows later level changes

    public function test_a_level_change_keeps_the_saved_reading_path_step_in_line(): void
    {
        $kid = $this->learner(['mastery_level' => 'Beginning', 'reading_rung' => 1]);

        $this->assertSame(3, ReadingLevel::rungAfterLevelChange($kid, 'Developing'), 'up lands on the lowest rung of the new level');
        $this->assertSame(1, ReadingLevel::rungAfterLevelChange($kid, 'Beginning'), 'same level keeps the rung');

        $kid->reading_rung = 4;
        $this->assertSame(2, ReadingLevel::rungAfterLevelChange($kid, 'Beginning'), 'down lands on the highest rung of the new level');
        $this->assertSame(5, ReadingLevel::rungAfterLevelChange($kid, 'Proficient'));

        $old = $this->learner(['mastery_level' => 'Developing', 'reading_rung' => null]);
        $this->assertNull(ReadingLevel::rungAfterLevelChange($old, 'Proficient'), 'a child checked before the ladder keeps working from the level alone');
    }
}
