<?php

namespace App\Services;

use App\Models\Activity;
use App\Models\Learner;
use App\Models\Notification;
use App\Models\ReadingCheck;
use App\Models\ReadingSession;
use App\Support\DiagnosticPlacement;
use App\Support\LetterNames;
use App\Support\NotSure;
use App\Support\PhilIri;
use App\Support\ReadingLevel;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;

/**
 * The first reading check (the panel's revision, December 2026). Every child does the same check on their own account, and
 * their reading level comes ONLY from it: what the Parent wrote when adding the child no longer places them.
 *
 *   Part 1  ten letters; 7 of 10 or more goes on, otherwise the check ends: Non-reader on Letter Explorer (rung 0).
 *   Part 2  ten short words; the same line, otherwise the check ends: Non-reader on Word Builder (rung 1).
 *   Part 3  the Grade 1, 2 and 3 stories, lowest first. Each story is read aloud, then five questions are answered (Tara
 *           reads them, the child may look back at the story). The story's level is Phil-IRI's (PhilIri: the Oral Reading
 *           Score and Comprehension Score against Table 7, the lower of the two by Table 8). Independent or Instructional
 *           goes on to the next story; Frustration, or the Grade 3 story, ends the check.
 *
 * The level for the class list is the level on the story of the child's OWN grade (Phil-IRI reports the grade level
 * passage). A child who stopped on Frustration before reaching it is at Frustration; one who did not reach the stories is a
 * Non-reader. Practice starts on the hardest story without Frustration (rung 4, 5 or 6), or on short sentences (rung 2) when
 * even the Grade 1 story was Frustration. The numbers are in config/diagnostic.php (`check`), the basis on /how-it-works.
 *
 * Every item comes from the curated bank (DiagnosticBank), so nothing is generated. One real implementation, called by the
 * website (through the background scoring worker) and by the phone API. The in-progress state lives in the cache, keyed by
 * learner, so a phone (no session cookie) sees the same state as the website. Nothing is saved to the child's readings until
 * the check ends: then every part becomes a Diagnostic reading, and the whole check one ReadingCheck record.
 */
class LearnerDiagnosticService
{
    // Bump when the shape of the saved state changes. A state of another version is started again (version 2 was the
    // staircase of the Parent's answers, before December 2026).
    private const STATE_VERSION = 3;

    /** The most items one check can have: letters, words and three stories. */
    public const MAX_PASSAGES = 5;

    public const MAX_UNCLEAR_ATTEMPTS = 3;

    private const STATE_TTL_HOURS = 24;

    /** The rung each story grade puts a child on, and the rung after Frustration on the Grade 1 story. */
    private const STORY_RUNG = [1 => 4, 2 => 5, 3 => 6];

    private const BELOW_STORIES_RUNG = 2;

    /**
     * Starts the check for a child (or returns the one already in progress). Each child gets one letters set, one words set and
     * one story per grade, rotated by child so two children on one device do not read the same things.
     */
    public function ensureBundleGenerated(Learner $learner): array
    {
        $existing = $this->diagnosticState($learner);
        if ($existing !== null && ($existing['version'] ?? null) === self::STATE_VERSION) {
            return $existing;
        }

        $ids = app(DiagnosticBank::class)->checkIds();
        $pick = fn (array $list, int $shift) => $list[($learner->id + $shift) % max(1, count($list))] ?? null;

        $steps = [
            ['part' => 'letters', 'activity_id' => $pick($ids['letters'], 0)],
            ['part' => 'words', 'activity_id' => $pick($ids['words'], 1)],
        ];
        foreach ($ids['stories'] as $grade => $storyIds) {
            $steps[] = ['part' => 'story', 'grade' => (int) $grade, 'activity_id' => $pick($storyIds, $grade + 1)];
        }

        $state = [
            'version' => self::STATE_VERSION,
            'steps' => $steps,
            'index' => 0,
            'results' => [],
            'level_before' => $learner->mastery_level,
            'started_at' => now()->toIso8601String(),
            // Captured once, before any reading of this check is saved (the first-reading badge needs it).
            'is_first_ever_reading' => ReadingSession::where('learner_id', $learner->id)->count() === 0,
        ];

        $this->putState($learner, $state);

        return $state;
    }

    /**
     * What the reading screen shows for an item: a row of letters, a list of words or a story, the direction, and the mic and
     * done wording.
     *
     * @return array{kind: string, part: string, label: string, prompt: string, micLabel: string, doneLabel: string, letters: list<array{upper: string, lower: string}>}
     */
    public function presentation(Activity $activity): array
    {
        if ($activity->isLetterCheck()) {
            return [
                'kind' => 'letters',
                'part' => 'letters',
                'label' => 'Letters',
                'prompt' => 'Say the name of each letter.',
                'micLabel' => 'Tap the mic, then say each letter out loud!',
                'doneLabel' => "I'm done!",
                'letters' => collect(explode(' ', trim((string) $activity->passage_text)))
                    ->filter()
                    ->map(fn (string $letter) => ['upper' => strtoupper($letter), 'lower' => strtolower($letter)])
                    ->values()
                    ->all(),
            ];
        }

        $isStory = ! empty($activity->follow_up_questions);
        $direction = trim((string) $activity->instructions);

        return [
            // Words and stories are both read as text, so a phone app built before December 2026 shows them as it always did.
            'kind' => 'passage',
            'part' => $isStory ? 'story' : 'words',
            'label' => $isStory ? 'Story' : 'Words',
            'prompt' => $direction !== '' ? $direction : 'Read this out loud.',
            'micLabel' => $isStory ? 'Tap the mic, then read the story out loud!' : 'Tap the mic, then read the words out loud!',
            'doneLabel' => "I'm done reading!",
            'letters' => [],
        ];
    }

    /**
     * The questions of a story, as the child sees them: the question, its kind and the choices, never the answer.
     *
     * @return list<array{question: string, kind: string, choices: list<string>}>
     */
    public function questionsFor(Activity $activity): array
    {
        return collect($activity->follow_up_questions ?: [])->map(fn (array $q) => [
            'question' => (string) ($q['question'] ?? ''),
            'kind' => (string) ($q['kind'] ?? 'literal'),
            'choices' => array_values($q['choices'] ?? []),
        ])->values()->all();
    }

    public function currentActivityId(array $state): int
    {
        if (($state['version'] ?? null) !== self::STATE_VERSION) {
            return 0;
        }

        return (int) ($state['steps'][$state['index']]['activity_id'] ?? 0);
    }

    /** Which item of the check the child is on, counted from 1 (the dots). */
    public function itemNumber(array $state): int
    {
        return (int) ($state['index'] ?? 0) + 1;
    }

    public function diagnosticState(Learner $learner): ?array
    {
        return Cache::get($this->stateCacheKey($learner));
    }

    /**
     * Whether the child has finished a first check: no check is in progress, and either a finished check record exists or
     * (children checked before December 2026) a reading check reading was saved together with a level.
     */
    public function hasGenuinelyCompletedDiagnostic(Learner $learner): bool
    {
        if ($this->diagnosticState($learner) !== null) {
            return false;
        }

        if (ReadingCheck::where('learner_id', $learner->id)->whereNotNull('finished_at')->exists()) {
            return true;
        }

        return $learner->mastery_level !== null
            && ReadingSession::where('learner_id', $learner->id)->where('session_type', 'Diagnostic')->exists();
    }

    /**
     * One recording of the check: scores it with the reading service, then moves the check on or ends it.
     *
     * @param  array<int|string, mixed>|null  $answers  a story's answers (the picked choice per question), sent with its recording
     * @param  array<int|string, mixed>|null  $lookedBack  which questions the child answered after looking back at the story
     * @param  bool  $questionsAsked  false for a phone app built before December 2026, which cannot show the questions: the
     *                                story is then judged on its word reading alone, and the record says so
     */
    public function recordAttempt(
        Learner $learner,
        array $state,
        Activity $activity,
        UploadedFile $audio,
        ReadingAiClient $readingAi,
        ?array $answers = null,
        ?array $lookedBack = null,
        bool $questionsAsked = true,
        string $channel = 'web',
    ): array {
        $outcome = $readingAi->analyze($audio, $activity);

        if ($outcome['unclear']) {
            $attempts = $this->incrementUnclearAttempts($learner);

            if ($attempts >= self::MAX_UNCLEAR_ATTEMPTS) {
                // The check is kept: the child comes back to this same item later, and nothing read so far is lost.
                $this->clearUnclearAttempts($learner);

                return ['status' => 'unclear', 'final' => true];
            }

            return ['status' => 'unclear', 'final' => false];
        }

        $this->clearUnclearAttempts($learner);

        // Words the app did not hear well are "not sure", left out (see NotSure).
        $result = NotSure::apply($outcome['result']);
        $step = $state['steps'][$state['index']];

        $entry = $step['part'] === 'story'
            ? $this->storyResult($step, $activity, $result, $questionsAsked ? ($answers ?? []) : null, $lookedBack ?? [])
            : $this->partResult($step, $activity, $result);
        $entry['channel'] = $channel;

        $state['results'][] = $entry;
        $state['index']++;

        $ends = match ($step['part']) {
            'letters', 'words' => ! $entry['passed'],
            default => $entry['profile'] === 'frustration' || ! isset($state['steps'][$state['index']]),
        };

        if ($ends) {
            return $this->finish($learner, $state, $channel);
        }

        $this->putState($learner, $state);

        return [
            'status' => 'continue',
            'message' => match ($step['part']) {
                'letters' => 'You know your letters! Now let us read some words.',
                'words' => 'Great reading! Now let us read a short story.',
                default => 'Wonderful! Let us try one more story.',
            },
            'passagesDone' => count($state['results']),
            'maxPassages' => self::MAX_PASSAGES,
        ];
    }

    /**
     * Ten letters or ten words: how many were right, out of the ones the checker heard clearly.
     *
     * @return array<string, mixed>
     */
    private function partResult(array $step, Activity $activity, array $result): array
    {
        $feedback = $result['accuracy']['word_feedback'] ?? [];
        $total = $correct = $notSure = 0;

        foreach ($feedback as $item) {
            $status = $item['status'] ?? 'correct';
            if ($status === 'insertion') {
                continue;
            }
            $total++;
            if (! empty($item['unsure'])) {
                $notSure++;
            } elseif ($status === 'correct') {
                $correct++;
            }
        }

        if ($total === 0) {
            $total = (int) $activity->word_count;
        }

        $counted = max(0, $total - $notSure);
        $percent = $counted > 0 ? round($correct / $counted * 100, 1) : 0.0;

        $items = [];
        foreach ($this->onThePage($activity, $feedback) as [$text, $entry]) {
            $state = ! empty($entry['unsure']) ? 'unsure' : (($entry['status'] ?? 'correct') === 'correct' ? 'right' : 'missed');
            $items[] = ['text' => $text, 'state' => $state, 'heard' => $state === 'missed' ? $this->heardAs($step['part'], $entry) : null];
        }

        return [
            'part' => $step['part'],
            'activity_id' => $activity->id,
            'title' => $activity->title,
            'correct' => $correct,
            'total' => $total,
            'notSure' => $notSure,
            'percent' => $percent,
            'passed' => $percent >= (float) config('diagnostic.check.go_on_at'),
            'items' => $items,
            'session' => $this->sessionFields($result, $percent, null),
        ];
    }

    /**
     * The words as the child saw them, each with what the checker said about it. Added words are left out: they are not on the page.
     *
     * @param  list<array<string, mixed>>  $feedback
     * @return list<array{0: string, 1: array<string, mixed>}>
     */
    private function onThePage(Activity $activity, array $feedback): array
    {
        $entries = array_values(array_filter($feedback, fn ($e) => ($e['status'] ?? 'correct') !== 'insertion'));

        $words = preg_split('/\s+/', trim((string) ($activity->passage_text ?: $activity->reference_text)), -1, PREG_SPLIT_NO_EMPTY);
        $words = array_values(array_filter(
            array_map(fn (string $w) => (string) preg_replace('/^[^\p{L}\p{N}]+|[^\p{L}\p{N}]+$/u', '', $w), $words),
            fn (string $w) => $w !== '',
        ));
        $same = count($words) === count($entries);

        return array_map(fn (array $e, int $i) => [$same ? $words[$i] : (string) ($e['reference'] ?? ''), $e], $entries, array_keys($entries));
    }

    /** What was heard instead of a missed word, or null when nothing was. A letter's name is written back as the letter. */
    private function heardAs(string $part, array $entry): ?string
    {
        $heard = trim((string) ($entry['spoken'] ?? ''));

        if (($entry['status'] ?? null) === 'deletion' || $heard === '') {
            return null;
        }

        return $part === 'letters' ? (LetterNames::letterFor($heard) ?? $heard) : $heard;
    }

    /**
     * One story: Phil-IRI's word reading and comprehension, the two levels and the profile, and the reading speed.
     *
     * @param  array<int|string, mixed>|null  $answers  null when the questions were not asked
     * @return array<string, mixed>
     */
    private function storyResult(array $step, Activity $activity, array $result, ?array $answers, array $lookedBack): array
    {
        $count = PhilIri::miscues($result['accuracy']['word_feedback'] ?? []);
        if ($count['words'] === 0) {
            $count['words'] = $count['counted'] = (int) $activity->word_count;
        }

        $wordScore = PhilIri::wordScore($count['counted'], $count['miscues']);
        $wordBand = PhilIri::wordBand($wordScore);

        $questions = null;
        $comprehension = null;
        $comprehensionBand = null;

        if ($answers !== null) {
            $items = [];
            $correct = 0;
            foreach ($activity->follow_up_questions ?: [] as $i => $q) {
                $picked = $answers[$i] ?? null;
                $right = is_string($picked) && $picked === ($q['answer'] ?? null);
                $correct += $right ? 1 : 0;
                $items[] = [
                    'kind' => $q['kind'] ?? 'literal',
                    'question' => $q['question'] ?? '',
                    'picked' => is_string($picked) ? $picked : null,
                    'answer' => $q['answer'] ?? null,
                    'correct' => $right,
                    'lookedBack' => ! empty($lookedBack[$i]),
                ];
            }

            $comprehension = PhilIri::comprehensionScore($correct, count($items));
            $comprehensionBand = $comprehension === null ? null : PhilIri::comprehensionBand($comprehension);
            $questions = ['correct' => $correct, 'total' => count($items), 'items' => $items];
        }

        $missed = [];
        foreach ($this->onThePage($activity, $result['accuracy']['word_feedback'] ?? []) as [$text, $entry]) {
            if (empty($entry['unsure']) && in_array($entry['status'] ?? 'correct', ['substitution', 'deletion'], true)) {
                $missed[] = ['word' => $text, 'heard' => $this->heardAs('story', $entry)];
            }
        }

        $seconds = PhilIri::secondsFrom($result['word_timestamps'] ?? null);
        $speed = PhilIri::speed($count['words'], $seconds)
            ?? (isset($result['speed']['wcpm']) ? (int) round((float) $result['speed']['wcpm']) : null);

        return [
            'part' => 'story',
            'grade' => (int) $step['grade'],
            'activity_id' => $activity->id,
            'title' => $activity->title,
            'words' => $count['words'],
            'counted' => $count['counted'],
            'notSure' => $count['notSure'],
            'miscues' => ['substitution' => $count['substitution'], 'omission' => $count['omission'], 'insertion' => $count['insertion'], 'total' => $count['miscues']],
            'wordScore' => $wordScore,
            'wordBand' => $wordBand,
            'questions' => $questions,
            'comprehension' => $comprehension,
            'comprehensionBand' => $comprehensionBand,
            'profile' => PhilIri::profile($wordBand, $comprehensionBand),
            'seconds' => $seconds,
            'speed' => $speed,
            'missed' => $missed,
            'session' => $this->sessionFields($result, $wordScore, $comprehension),
        ];
    }

    /** What one item's ReadingSession will hold. */
    private function sessionFields(array $result, float $accuracy, ?float $comprehension): array
    {
        return [
            'accuracy_percent' => $accuracy,
            'comprehension_score' => $comprehension,
            'wcpm' => $result['speed']['wcpm'] ?? null,
            'speed_score' => $result['speed']['speed_score'] ?? null,
            'prosody_score' => $result['prosody']['prosody_score'] ?? null,
            'skipped_word_count' => $result['accuracy']['deletions'] ?? null,
            'substitution_count' => $result['accuracy']['substitutions'] ?? null,
            'insertion_count' => $result['accuracy']['insertions'] ?? null,
            'word_feedback' => $result['accuracy']['word_feedback'] ?? null,
        ];
    }

    /**
     * The level and where practice starts, from the parts and stories read.
     *
     * @return array{band: string, rung: int}
     */
    public static function placement(string $gradeLevel, array $results): array
    {
        $stories = array_values(array_filter($results, fn ($r) => ($r['part'] ?? null) === 'story'));

        if ($stories === []) {
            $words = collect($results)->firstWhere('part', 'words');

            return ['band' => 'non', 'rung' => $words === null ? 0 : 1];
        }

        $grade = max(1, min(3, (int) preg_replace('/\D/', '', $gradeLevel)));
        $own = collect($stories)->firstWhere('grade', $grade);
        $band = $own['profile'] ?? 'frustration';

        $placed = collect($stories)->filter(fn ($s) => $s['profile'] !== 'frustration')->max('grade');
        $rung = $placed === null ? self::BELOW_STORIES_RUNG : self::STORY_RUNG[(int) $placed];

        return ['band' => $band, 'rung' => $rung];
    }

    /** The end of the check: the readings, the record, the level, the notice to the parents. */
    private function finish(Learner $learner, array $state, string $channel): array
    {
        $placement = self::placement((string) $learner->grade_level, $state['results']);
        $rungKey = DiagnosticPlacement::ladder()[$placement['rung']];
        $finalLevel = DiagnosticPlacement::masteryOf($rungKey);

        foreach ($state['results'] as $entry) {
            ReadingSession::create($entry['session'] + [
                'learner_id' => $learner->id,
                'activity_id' => $entry['activity_id'],
                'pronunciation_score' => null,
                'fluency_score' => null,
                'mispronunciation_count' => null,
                'repetition_count' => null,
                'level_before' => $state['level_before'],
                'level_after' => $finalLevel,
                'flagged_needs_attention' => $entry['part'] === 'story' ? $entry['profile'] === 'frustration' : ! $entry['passed'],
                'session_type' => 'Diagnostic',
                'initiated_by' => 'Parent',
            ]);
        }

        $clean = fn (array $r) => collect($r)->except('session')->all();
        $parts = collect($state['results'])->whereIn('part', ['letters', 'words'])->map($clean)->values()->all();
        $stories = collect($state['results'])->where('part', 'story')->map($clean)->values()->all();
        $letters = collect($parts)->firstWhere('part', 'letters');
        $words = collect($parts)->firstWhere('part', 'words');

        ReadingCheck::create([
            'learner_id' => $learner->id,
            'grade_level' => (string) $learner->grade_level,
            'letters_correct' => $letters['correct'] ?? null,
            'letters_total' => $letters['total'] ?? null,
            'words_correct' => $words['correct'] ?? null,
            'words_total' => $words['total'] ?? null,
            'parts' => $parts,
            'stories' => $stories,
            'band' => $placement['band'],
            'start_rung' => $placement['rung'],
            'channel' => $channel,
            'started_at' => $state['started_at'] ?? now(),
            'finished_at' => now(),
        ]);

        $learner->update([
            'mastery_level' => $finalLevel,
            'reading_rung' => $placement['rung'],
            'rung_changed_at' => now(), // readings after this moment count toward the next step
            'reading_band' => $placement['band'],
            'reading_band_rung' => $placement['rung'],
        ]);

        Notification::notifyForLearner(
            $learner,
            Notification::TYPE_LEVEL_CONFIRMED,
            // Parents read the child's own step name (what the child sees on their Home screen); the numbers are on the child's page.
            "{$learner->first_name}'s first reading check is done. {$learner->first_name} starts on the ".ReadingLevel::stepName($learner)." step. Open {$learner->first_name}'s page to see how the level was worked out.",
            includeTeacher: false
        );

        // The recommender's own 0 to 100 scale: where the child was placed and how well they read there.
        $last = collect($state['results'])->last();
        $placedAccuracy = $placement['rung'] >= 4
            ? (float) (collect($stories)->firstWhere('grade', $placement['rung'] - 3)['wordScore'] ?? 0)
            : (float) ($last['wordScore'] ?? $last['percent'] ?? 0);
        $this->initializeAdaptiveRecommendation($learner, DiagnosticPlacement::score($rungKey, $placedAccuracy), $rungKey);

        $this->clearState($learner);

        // Awarded only when this check really was the child's very first reading (captured before anything was saved).
        $newBadges = app(BadgeService::class)->checkAfterDiagnosticFinish($learner->fresh(), (bool) $state['is_first_ever_reading']);

        $fresh = $learner->fresh();

        return [
            'status' => 'finished',
            'learner' => $fresh,
            'finalLevel' => $finalLevel,
            // Warm and non-numeric: the child sees only their step, never a score or a level name.
            'resultLabel' => 'You are a '.ReadingLevel::stepName($fresh).'!',
            'newBadges' => $newBadges,
        ];
    }

    private function initializeAdaptiveRecommendation(Learner $learner, float $placementScore, ?string $rung = null): void
    {
        app(AdaptiveLearningService::class)->initializeFromDiagnostic($learner, $placementScore, $rung);
    }

    private function putState(Learner $learner, array $state): void
    {
        Cache::put($this->stateCacheKey($learner), $state, now()->addHours(self::STATE_TTL_HOURS));
    }

    private function clearState(Learner $learner): void
    {
        Cache::forget($this->stateCacheKey($learner));
    }

    private function incrementUnclearAttempts(Learner $learner): int
    {
        $key = $this->unclearCacheKey($learner);
        $attempts = Cache::get($key, 0) + 1;
        Cache::put($key, $attempts, now()->addHours(self::STATE_TTL_HOURS));

        return $attempts;
    }

    private function clearUnclearAttempts(Learner $learner): void
    {
        Cache::forget($this->unclearCacheKey($learner));
    }

    private function stateCacheKey(Learner $learner): string
    {
        return "diagnostic_state:{$learner->id}";
    }

    private function unclearCacheKey(Learner $learner): string
    {
        return "diagnostic_unclear_attempts:{$learner->id}";
    }
}
