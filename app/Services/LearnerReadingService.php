<?php

namespace App\Services;

use App\Models\Activity;
use App\Models\Learner;
use App\Models\Notification;
use App\Models\PersonalWordBank;
use App\Models\ReadingSession;
use App\Support\NotSure;
use App\Support\ReadingLevel;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * The real scoring/mastery/adaptive-recommendation logic behind a Practice
 * reading submission — extracted out of LearnerReadingController (which
 * used to keep all of this as `private` methods returning Blade Views
 * directly) so the same, single implementation can be called by both the
 * web controller (renders a Blade view) and the mobile API controller
 * (renders JSON). Nothing about the scoring math, mastery thresholds, or
 * Adaptive_Recommendator calls changed in this extraction — every method
 * here is a straight move, not a rewrite. See docs/HISTORY.md's "Mobile API
 * layer" entry for the reasoning.
 *
 * The "3 unclear attempts" counter used to live in the web session
 * (session()->get/put), which a Sanctum-token-authenticated mobile request
 * never carries. Moved to the database cache store (config/cache.php's
 * default), keyed by learner+activity — works identically for both
 * channels, and is no less correct for the web flow than a session was.
 */
class LearnerReadingService
{

    public const MAX_UNCLEAR_ATTEMPTS = 3;

    /** Practice tries before a real reading. They count for nothing: no points, no streak, no level, nothing saved. */
    public const MAX_PRACTICE_TRIES = 2;

    private const PRACTICE_TRIES_TTL_HOURS = 12;

    private const UNCLEAR_ATTEMPTS_TTL_HOURS = 6;

    /**
     * Runs a real attempt through Reading-api, then either records the
     * unclear-attempt count or scores and persists a real ReadingSession.
     * Returns a plain data array — no View, no HTTP concerns — so both
     * the Blade and JSON controllers render the exact same computed
     * result their own way.
     */
    public function recordAttempt(Learner $learner, Activity $activity, UploadedFile $audio, ?array $answers, ReadingAiClient $readingAi): array
    {
        $comprehension = $this->scoreComprehensionQuiz($activity, $answers);

        $outcome = $readingAi->analyze(
            $audio,
            $activity,
            $comprehension['score'] ?? null,
        );

        if ($outcome['unclear']) {
            $attempts = $this->incrementUnclearAttempts($learner, $activity);
            $final = $attempts >= self::MAX_UNCLEAR_ATTEMPTS;

            if ($final) {
                $this->clearUnclearAttempts($learner, $activity);
            }

            return ['status' => 'unclear', 'final' => $final];
        }

        // A real attempt got scored — clear any unclear-attempt counter for
        // this Learner+Activity so a future fresh attempt starts clean.
        $this->clearUnclearAttempts($learner, $activity);

        // Words the app did not hear well are "not sure", left out of the score (see NotSure).
        return ['status' => 'scored'] + $this->scoreAndPersist($learner, $activity, NotSure::apply($outcome['result']), $comprehension);
    }

    public static function practiceKey(Learner $learner, Activity $activity): string
    {
        return "practice-tries:{$learner->id}:{$activity->id}";
    }

    /** How many practice tries a child has left on this activity (resets on its own after a while). */
    public function practiceTriesLeft(Learner $learner, Activity $activity): int
    {
        return max(0, self::MAX_PRACTICE_TRIES - (int) Cache::get(self::practiceKey($learner, $activity), 0));
    }

    /**
     * Where the practice stage of a reading starts: Listen, Your turn (two free tries) or Read for real. A child who
     * has already read this activity for real goes straight to reading, and so does one whose tries are used up;
     * $stage (listen, try or real) picks one on purpose. The website and the phone API both ask this one place.
     *
     * @return array{triesLeft:int, startAt:'listen'|'try'|'real'}
     */
    public function practiceStage(Learner $learner, Activity $activity, ?string $stage = null): array
    {
        $left = $this->practiceTriesLeft($learner, $activity);
        $start = in_array($stage, ['listen', 'try', 'real'], true)
            ? $stage
            : ($activity->hasCompletedPracticeReadingFor($learner) ? 'real' : 'listen');

        if ($start === 'try' && $left === 0) {
            $start = 'real';
        }

        return ['triesLeft' => $left, 'startAt' => $start];
    }

    /**
     * One practice try before the real reading. It is a free attempt (recordFreeReattempt): the same
     * word by word feedback, nothing saved. A try that could not be heard does not use up a try.
     */
    public function recordPractice(Learner $learner, Activity $activity, UploadedFile $audio, ReadingAiClient $readingAi): array
    {
        $outcome = $this->recordFreeReattempt($activity, $audio, $readingAi);

        if ($outcome['status'] === 'scored') {
            $key = self::practiceKey($learner, $activity);
            Cache::put($key, (int) Cache::get($key, 0) + 1, now()->addHours(self::PRACTICE_TRIES_TTL_HOURS));
        }

        return $outcome + ['triesLeft' => $this->practiceTriesLeft($learner, $activity)];
    }

    /**
     * My Bookshelf's "Read Again" — a real Reading-api score and the same
     * real word-by-word feedback a normal reading gets, but deliberately
     * skips everything scoreAndPersist() does: no ReadingSession row, no
     * mastery/points/streak change, no PersonalWordBank entries, no
     * notification, no Adaptive_Recommendator call, no badge check. A
     * confirmed decision: re-reading a favorite from the shelf is free
     * practice, the same "clean separation from the real reading-
     * achievement system" reasoning already established for Practice
     * Games — otherwise a Learner could re-read one easy Activity
     * repeatedly to inflate their real level/points/streak. No comprehension
     * quiz either — that's tied to the real scoring pipeline this
     * deliberately bypasses. Never persists an unclear-attempt counter:
     * since nothing is at stake, a Learner can simply try again as many
     * times as they want.
     */
    public function recordFreeReattempt(Activity $activity, UploadedFile $audio, ReadingAiClient $readingAi): array
    {
        $outcome = $readingAi->analyze($audio, $activity);

        if ($outcome['unclear']) {
            return ['status' => 'unclear'];
        }

        $result = NotSure::apply($outcome['result']);
        $accuracy = (float) ($result['accuracy']['accuracy_score'] ?? 0);
        $wcpm = $result['speed']['wcpm'] ?? null;

        $breakdown = $this->buildWordBreakdown(
            $result['accuracy']['word_feedback'] ?? [],
            $result['word_timestamps'] ?? []
        );

        return [
            'status' => 'scored',
            'accuracy' => $accuracy,
            'wcpm' => $wcpm,
            'wordBreakdown' => $breakdown['words'],
            'extraWordsSaid' => $breakdown['extraWordsSaid'],
            'wordsToPractice' => $breakdown['practiceCount'],
            'wordCounts' => NotSure::counts($result['accuracy']['word_feedback'] ?? null),
        ];
    }

    /**
     * Only meaningful for reading_comprehension-competency Activities —
     * confirmed via gemini_activity_gen's own real source that
     * follow_up_questions ONLY exist for that competency, enforced by its
     * own server-side validation, so every other Activity type simply has
     * none and this returns null immediately. Never trusts a client-
     * submitted score directly: the submitted $answers are raw picked
     * choice text per question index, checked here against the Activity's
     * own real stored `answer` field.
     */
    public function scoreComprehensionQuiz(Activity $activity, ?array $answers): ?array
    {
        $questions = ($activity->competency === 'reading_comprehension') ? ($activity->follow_up_questions ?: []) : [];

        if (empty($questions) || $answers === null) {
            return null;
        }

        $breakdown = [];
        $correctCount = 0;

        foreach ($questions as $i => $question) {
            $picked = $answers[$i] ?? null;
            $isCorrect = $picked !== null && $picked === $question['answer'];
            if ($isCorrect) {
                $correctCount++;
            }

            $breakdown[] = [
                'question' => $question['question'],
                'picked' => $picked,
                'correctAnswer' => $question['answer'],
                'isCorrect' => $isCorrect,
            ];
        }

        $total = count($questions);

        return [
            'score' => $total > 0 ? round(($correctCount / $total) * 100, 2) : null,
            'correctCount' => $correctCount,
            'totalCount' => $total,
            'breakdown' => $breakdown,
        ];
    }

    private function scoreAndPersist(Learner $learner, Activity $activity, array $result, ?array $comprehension = null): array
    {
        $accuracy = (float) ($result['accuracy']['accuracy_score'] ?? 0);
        $wcpm = $result['speed']['wcpm'] ?? null;
        $speedScore = $result['speed']['speed_score'] ?? null;
        $prosodyScore = $result['prosody']['prosody_score'] ?? null;
        $comprehensionScore = $comprehension['score'] ?? null;

        // One reading never moves a child a whole level. The step moves one at a time, on repeated strong readings of
        // real length (or two weak ones in a row), and the stored level follows the step. See ReadingProgression.
        $progress = app(ReadingProgression::class)->evaluate($learner, $activity, $accuracy);
        $levelBefore = $progress['levelBefore'];
        $levelAfter = $progress['levelAfter'];
        $pointsEarned = (int) round($accuracy / 2);

        $initiatedBy = $activity->initiatedBySourceFor($learner);

        $session = ReadingSession::create([
            'learner_id' => $learner->id,
            'activity_id' => $activity->id,
            'accuracy_percent' => $accuracy,
            'wcpm' => $wcpm,
            'speed_score' => $speedScore,
            'prosody_score' => $prosodyScore,
            'comprehension_score' => $comprehensionScore,
            'pronunciation_score' => null,
            'fluency_score' => null,
            'mispronunciation_count' => null,
            'skipped_word_count' => $result['accuracy']['deletions'] ?? null,
            'substitution_count' => $result['accuracy']['substitutions'] ?? null,
            'repetition_count' => null,
            'insertion_count' => $result['accuracy']['insertions'] ?? null,
            'word_feedback' => $result['accuracy']['word_feedback'] ?? null,
            'level_before' => $levelBefore,
            'level_after' => $levelAfter,
            'rung_before' => $progress['rungBefore'],
            'rung_after' => $progress['rungAfter'],
            'flagged_needs_attention' => $accuracy < 70,
            'session_type' => 'Practice',
            'initiated_by' => $initiatedBy,
        ]);

        // The child's own word bank: new misses go in, words they now read right move toward mastered.
        app(WordBank::class)->record($learner, $session, (array) ($result['accuracy']['word_feedback'] ?? []));

        $learner->update([
            'mastery_level' => $levelAfter,
            'points' => $learner->points + $pointsEarned,
            'streak' => $learner->streak + 1,
        ] + ($progress['moved'] ? ['reading_rung' => $progress['rungAfter'], 'rung_changed_at' => now()] : []));

        app(AdaptiveLearningService::class)->recordAttempt($learner, $activity, $session, $result, $comprehensionScore);

        $this->notifyForSession($learner, $activity, $session, $progress);

        $levelChanged = $levelBefore !== $levelAfter;
        $levelWentUp = $progress['moved'] === 'up';

        // Checked after the streak/mastery_level update above, so the
        // service sees the Learner's real new values (a fresh streak of
        // exactly 3, not the pre-increment 2) — and only "genuinely
        // leveled up" (changed AND upward, not a downward move or a
        // same-tier no-op at the Proficient ceiling) earns the badge,
        // the same distinction the results screen itself already draws
        // between levelChanged and levelWentUp.
        $newBadges = app(BadgeService::class)->checkAfterPracticeReading($learner->fresh(), $levelWentUp);

        $breakdown = $this->buildWordBreakdown(
            $result['accuracy']['word_feedback'] ?? [],
            $result['word_timestamps'] ?? []
        );

        return [
            'activity' => $activity,
            'learner' => $learner->fresh(),
            'accuracy' => $accuracy,
            'wcpm' => $wcpm,
            'levelBefore' => $levelBefore,
            'levelAfter' => $levelAfter,
            'levelChanged' => $levelChanged,
            'levelWentUp' => $levelWentUp,
            'progress' => $progress,
            'pointsEarned' => $pointsEarned,
            'wordBreakdown' => $breakdown['words'],
            'extraWordsSaid' => $breakdown['extraWordsSaid'],
            'wordsToPractice' => $breakdown['practiceCount'],
            'wordCounts' => NotSure::counts($result['accuracy']['word_feedback'] ?? null),
            'comprehension' => $comprehension,
            'newBadges' => $newBadges,
        ];
    }

    /**
     * Maps Reading-api's real word_feedback statuses onto the five the
     * results screen shows — correct/skip/mispronounced/sub/repeated. See
     * the original LearnerReadingController history in docs/HISTORY.md for the
     * full reasoning; unchanged here, just relocated.
     */
    private function buildWordBreakdown(array $wordFeedback, array $wordTimestamps): array
    {
        $words = [];
        $extraWordsSaid = [];
        $repeatedSpokenIndexes = $this->detectRepeatedSpokenIndexes($wordTimestamps);
        $spokenIndex = 0;

        foreach ($wordFeedback as $entry) {
            $status = $entry['status'] ?? 'correct';

            if ($status === 'deletion') {
                $words[] = ['text' => $entry['reference'] ?? '', 'status' => 'skip', 'heard' => null];

                continue;
            }

            if (! empty($entry['unsure'])) {
                // Heard too faintly to tell what was said: neither right nor wrong (see NotSure).
                $words[] = ['text' => $entry['reference'] ?? '', 'status' => 'unsure', 'heard' => null];
                $spokenIndex++;

                continue;
            }

            if ($status === 'insertion') {
                // A word the recognizer split in two is one word read right, not an extra word (SpeechNormalizer).
                if (! empty($entry['spoken']) && empty($entry['merged'])) {
                    $extraWordsSaid[] = $entry['spoken'];
                }

                $spokenIndex++;

                continue;
            }

            // A letter said as one word with the letter before it uses no spoken word of its own (LetterNames).
            if (! empty($entry['covered'])) {
                $words[] = ['text' => $entry['reference'] ?? '', 'status' => 'correct', 'heard' => null];

                continue;
            }

            $isRepeat = isset($repeatedSpokenIndexes[$spokenIndex]);
            $spokenIndex++;

            if ($status === 'correct') {
                $words[] = [
                    'text' => $entry['reference'] ?? '',
                    'status' => $isRepeat ? 'repeated' : 'correct',
                    'heard' => null,
                ];

                continue;
            }

            $words[] = [
                'text' => $entry['reference'] ?? '',
                'status' => $this->looksLikeMispronunciation($entry['reference'] ?? '', $entry['spoken'] ?? '')
                    ? 'mispronounced'
                    : 'sub',
                'heard' => $entry['spoken'] ?? null,
            ];
        }

        $practiceCount = empty($wordFeedback) ? null : count(array_filter($words, fn (array $w) => ! in_array($w['status'], ['correct', 'unsure'], true)));

        return ['words' => $words, 'extraWordsSaid' => $extraWordsSaid, 'practiceCount' => $practiceCount];
    }

    private function detectRepeatedSpokenIndexes(array $wordTimestamps): array
    {
        $repeated = [];

        for ($i = 1; $i < count($wordTimestamps); $i++) {
            $prev = strtolower(trim($wordTimestamps[$i - 1]['word'] ?? ''));
            $curr = strtolower(trim($wordTimestamps[$i]['word'] ?? ''));

            if ($prev !== '' && $prev === $curr) {
                $repeated[$i - 1] = true;
                $repeated[$i] = true;
            }
        }

        return $repeated;
    }

    private function looksLikeMispronunciation(string $reference, string $spoken): bool
    {
        $reference = strtolower(trim($reference));
        $spoken = strtolower(trim($spoken));

        if ($reference === '' || $spoken === '') {
            return false;
        }

        if (metaphone($reference) === metaphone($spoken)) {
            return true;
        }

        $maxLen = max(strlen($reference), strlen($spoken));

        return $maxLen > 0 && (1 - (levenshtein($reference, $spoken) / $maxLen)) >= 0.5;
    }

    private function notifyForSession(Learner $learner, Activity $activity, ReadingSession $session, array $progress): void
    {
        $accuracy = round($session->accuracy_percent);
        $summary = "{$learner->first_name} read \"{$activity->title}\" with {$accuracy}% accuracy";
        // The parent's sentence says the same thing in the child's own step names (Letter Explorer ... Story Reader), never the
        // school's reading levels, which are for the teacher.
        $forParent = $summary;
        $stepAfter = isset($progress['rungAfter']) ? ReadingLevel::stepNameForRung((int) $progress['rungAfter']) : null;
        if ($progress['moved'] === 'up') {
            $summary .= ", and moved up to {$progress['rungLabelAfter']} ({$progress['stepAfter']})";
            // When the move crosses into a higher reading level, say so: the child joins the next reading group in their class.
            $after = ReadingLevel::bandAt($learner, (int) $progress['rungAfter']);
            $summary .= ReadingLevel::BAND_ORDER[$after] > ReadingLevel::BAND_ORDER[ReadingLevel::bandAt($learner, (int) $progress['rungBefore'])]
                ? ', now at the '.ReadingLevel::bandShort($after).' level.'
                : '.';
            $forParent .= ReadingLevel::stepForRung((int) $progress['rungAfter']) !== ReadingLevel::stepForRung((int) $progress['rungBefore'])
                ? ", and moved up to {$stepAfter}."
                : '.';
        } elseif ($progress['moved'] === 'down') {
            $summary .= ", and was moved back to {$progress['rungLabelAfter']} for more practice.";
            $forParent .= ReadingLevel::stepForRung((int) $progress['rungAfter']) !== ReadingLevel::stepForRung((int) $progress['rungBefore'])
                ? ", and moved back to {$stepAfter} for more practice."
                : '.';
        } else {
            $summary .= '.';
            $forParent .= '.';
        }

        Notification::notifyForLearner($learner, Notification::TYPE_SESSION_SUMMARY, $summary, parentMessage: $forParent);

        if ($session->flagged_needs_attention) {
            Notification::notifyForLearner(
                $learner,
                Notification::TYPE_NEEDS_ATTENTION,
                "{$learner->first_name} needs attention. Their session on \"{$activity->title}\" scored {$accuracy}% and was flagged for extra support."
            );
        }
    }

    private function incrementUnclearAttempts(Learner $learner, Activity $activity): int
    {
        $key = $this->unclearCacheKey($learner, $activity);
        $attempts = Cache::get($key, 0) + 1;
        Cache::put($key, $attempts, now()->addHours(self::UNCLEAR_ATTEMPTS_TTL_HOURS));

        return $attempts;
    }

    private function clearUnclearAttempts(Learner $learner, Activity $activity): void
    {
        Cache::forget($this->unclearCacheKey($learner, $activity));
    }

    /**
     * Keyed by Learner ID too, not just Activity — the same shared
     * underlying store could otherwise let a second Learner switching in
     * on the same device/session inherit the first Learner's count for
     * the same Activity.
     */
    private function unclearCacheKey(Learner $learner, Activity $activity): string
    {
        return "unclear_attempts:{$learner->id}:{$activity->id}";
    }
}
