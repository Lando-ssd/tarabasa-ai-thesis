<?php

namespace App\Services;

use App\Models\Activity;
use App\Models\GamePlay;
use App\Models\Learner;
use App\Support\ErrorPatterns;
use App\Support\NotSure;
use App\Support\ReadingLevel;
use App\Support\SoundHunt;
use App\Support\SyllableMethod;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

/**
 * Practice Games: the rules the website's GameController and the phone app's API both use, in one place so the two can
 * never disagree about what a level is, what a game offers, whether something the child read aloud was heard, or how a
 * finished game is reported.
 *
 * Every game is a reading game: the child reads something out loud (Balloon Pop a word, Word Train a row of words or letters,
 * Sentence Stars a sentence) and the same speech checker that scores readings listens. Practice Games are free play: no
 * points, no streak, no level, and nothing a child says is kept. The one thing a finished session reports is a game_plays
 * row, so the ten Games badges can be earned. ("My words", App\Services\MyWords, also uses listen() and keeps only the
 * word's dot and the day it was earned.)
 *
 * They adapt to the child in two ways, both from data the app already has: the level a game STARTS at comes from the child's
 * step on the reading path, and what a game OFFERS comes first from the words the child has been missing and the kind of
 * mistake they make most (see ErrorPatterns), then from their Teacher's own words and the topics they like, and last from the
 * starter set. The words and sentences are rows in the database (App\Services\PracticeMaterial), not lists in a file.
 */
class PracticeGameService
{
    /** How many cars Word Train has at each level: words for most children, letters for a child still on the letters step. */
    public const TRAIN_CARS = [
        'words' => [1 => 3, 2 => 4, 3 => 5],
        'letters' => [1 => 4, 2 => 5, 3 => 6],
    ];

    /**
     * The level a game starts a child at, from where they are on the reading path (the step set by the first reading check and
     * later readings, or the parent's description before the check): letters and first words start at level 1, short sentences
     * and longer ones at level 2, stories at level 3. A child can climb from there in one sitting, never fall back.
     */
    public function startLevel(Learner $learner): int
    {
        $rung = ReadingLevel::rung($learner);

        if ($rung === null) {
            // No step known yet: the grade is the next best guess.
            return max(1, min(3, (int) substr((string) $learner->grade_level, 6)));
        }

        return match (true) {
            $rung >= (int) config('practice_games.level_3_from_step') => 3,
            $rung >= (int) config('practice_games.level_2_from_step') => 2,
            default => 1,
        };
    }

    /**
     * The words Balloon Pop and Word Train can use at each of the three levels, in the order a round is filled:
     *   struggling  the child's own missed words (from their real readings), by length;
     *   favoured    words that practise the child's main kind of mistake (see ErrorPatterns), from the starter set and the Teacher's own;
     *   classWords  the Teacher's own words for this class;
     *   topicWords  words of the topics the child likes (their parent ticked them);
     *   fallback    the level's words to top up with: the class's and topic words first, then the starter set (so an older phone app,
     *               which does not know the two lists above, still uses them).
     * Starter words a Teacher hid for their class are not here. A game never offers a word the level does not have.
     *
     * @return array<int, array{struggling: list<string>, fallback: list<string>, favoured: list<string>, classWords: list<string>, topicWords: list<string>}>
     */
    public function wordLevels(Learner $learner): array
    {
        // Words the child missed first, then ones they are improving on that are due another look.
        $strugglingWords = app(WordBank::class)->practiceWords($learner);
        $pattern = ErrorPatterns::mainPattern(ErrorPatterns::forLearner($learner));
        $pools = app(PracticeMaterial::class)->poolsFor($learner)['words'];

        $levels = [];
        foreach ([1, 2, 3] as $level) {
            $starter = $pools[$level]['starter'];
            $class = $pools[$level]['class'];
            $topic = $pools[$level]['topic'];

            $favoured = array_values(array_filter(
                array_merge($starter, $class),
                fn ($word) => ErrorPatterns::practisesPattern($word, $pattern)
            ));

            // A child who reads longer words in pieces is offered the syllable method's two-syllable words (closed syllables first),
            // whatever the level's word length: the level only says how many words and how fast, and this is the word shape to practise.
            // Words the speech checker did not hear reliably on their own (`alone` false) are left out: a game checks one word at a time.
            if ($pattern === 'syllables') {
                $favoured = array_values(array_unique(array_merge(
                    $favoured,
                    array_column(array_filter(SyllableMethod::words(), fn (array $w) => $w['level'] <= $level && ($w['alone'] ?? true)), 'word')
                )));
            }

            $levels[$level] = [
                'struggling' => $strugglingWords
                    ->filter(fn ($word) => $this->wordLengthMatchesLevel(strlen($word), $level))
                    ->values()
                    ->all(),
                'fallback' => array_values(array_unique(array_merge($class, $topic, $starter))),
                'favoured' => $favoured,
                'classWords' => $class,
                'topicWords' => $topic,
            ];
        }

        return $levels;
    }

    private function wordLengthMatchesLevel(int $length, int $level): bool
    {
        return match ($level) {
            1 => $length === 3,
            2 => $length === 4,
            default => $length >= 5,
        };
    }

    /**
     * What Word Train offers. A child who is still on the letters step gets rows of letters (the same six-letter sets the first
     * reading check uses, so their names are what the speech checker can recognise); everyone else gets rows of words from the
     * same pools Balloon Pop uses.
     *
     * @return array{mode: 'letters'|'words', cars: array<int,int>, levels: array<int, array{struggling: list<string>, fallback: list<string>, favoured: list<string>, classWords?: list<string>, topicWords?: list<string>}>}
     */
    public function trainLevels(Learner $learner): array
    {
        if (ReadingLevel::rung($learner) !== 0) {
            return ['mode' => 'words', 'cars' => self::TRAIN_CARS['words'], 'levels' => $this->wordLevels($learner)];
        }

        $sets = config('diagnostic.letters.sets');
        $pool = [];
        $levels = [];
        foreach ([1, 2, 3] as $level) {
            // Each level adds one more set, so level 3 draws on all eighteen letters.
            $pool = array_merge($pool, array_map('strtolower', $sets[$level - 1]['letters']));
            $levels[$level] = ['struggling' => [], 'favoured' => [], 'fallback' => $pool];
        }

        return ['mode' => 'letters', 'cars' => self::TRAIN_CARS['letters'], 'levels' => $levels];
    }

    /**
     * What Sentence Stars offers at each level: "preferred" first the sentences that contain a word the child has been missing or that
     * practise their main kind of mistake (when there is one), then "classSentences" (the Teacher's own, for this class), and the rest
     * of the level. A game never offers a sentence the level does not have.
     *
     * @return array<int, array{preferred: list<string>, fallback: list<string>, classSentences: list<string>}>
     */
    public function sentenceLevels(Learner $learner): array
    {
        $practice = app(WordBank::class)->practiceWords($learner)->map(fn ($w) => strtolower((string) $w))->all();
        $pattern = ErrorPatterns::mainPattern(ErrorPatterns::forLearner($learner));
        $pools = app(PracticeMaterial::class)->poolsFor($learner)['sentences'];

        // The method's words in a sentence (step 4 of the syllable method), offered first to a child who reads longer words in pieces.
        $syllableSentences = $pattern === 'syllables' ? SyllableMethod::sentencesByLength() : [];

        $levels = [];
        foreach ([1, 2, 3] as $level) {
            $class = $pools[$level]['class'];
            $all = array_values(array_unique(array_merge($class, $pools[$level]['starter'])));

            $levels[$level] = [
                'preferred' => array_values(array_filter($all, function (string $sentence) use ($practice, $pattern) {
                    foreach (self::wordsOf($sentence) as $word) {
                        if (in_array($word, $practice, true) || ErrorPatterns::practisesPattern($word, $pattern)) {
                            return true;
                        }
                    }

                    return false;
                })),
                'fallback' => $all,
                'classSentences' => $class,
            ];

            if ($syllableSentences !== []) {
                // At the front, so the pattern is practised first; they stay out of the level's fixed list for every other child.
                $levels[$level]['preferred'] = array_values(array_unique(array_merge($syllableSentences[$level], $levels[$level]['preferred'])));
                $levels[$level]['fallback'] = array_values(array_unique(array_merge($levels[$level]['fallback'], $syllableSentences[$level])));
            }
        }

        return $levels;
    }

    /**
     * The level Syllable Steps starts a child at, or null when the game is not for them. The three levels are the syllable method's own
     * word levels (config/syllable_method.php): CVC + CVC, then CVC + CVCe, then CVC + VC, and the level follows the child's step on the
     * reading path. A child still on the Letters step has no word level (they have not met words yet), so the game is not offered to
     * them: the teacher's notes suggest clapping the parts of spoken words with them instead, which needs no letters. A child with no
     * known step is not offered it either, since the games sit behind the first reading check, which sets one.
     */
    public function syllableStartLevel(Learner $learner): ?int
    {
        return SyllableMethod::levelForRung(ReadingLevel::rung($learner));
    }

    /**
     * What Syllable Steps offers at each of the three levels, as words with their parts and the sentence the child reads at the end:
     *   own     words the child has missed (from their real readings) that are in the method's list, so the game works on them first;
     *   level   the level's own words;
     *   review  the easier levels' words, for a round that has used up the level's own (level 2 has only five words).
     * A word is only ever read inside its sentence: the parts are not words, so they are never scored (see config/syllable_method.php).
     * That is why a word the speech checker missed on its own (`alone` false) is fine here, unlike in Balloon Pop.
     *
     * @return array<int, array{own: list<array>, level: list<array>, review: list<array>}>
     */
    public function syllableLevels(Learner $learner): array
    {
        $missed = app(WordBank::class)->practiceWords($learner)->map(fn ($w) => strtolower((string) $w))->all();
        $entry = fn (array $w) => ['word' => $w['word'], 'parts' => $w['parts'], 'sentence' => $w['sentence']];

        $levels = [];
        foreach ([1, 2, 3] as $level) {
            $own = [];
            foreach ($missed as $word) {
                $found = SyllableMethod::find($word);
                if ($found !== null && $found['level'] <= $level) {
                    $own[$found['word']] = $entry($found);
                }
            }

            $levels[$level] = [
                'own' => array_values($own),
                'level' => array_map($entry, SyllableMethod::words($level)),
                'review' => array_map($entry, array_filter(SyllableMethod::words(), fn (array $w) => $w['level'] < $level)),
            ];
            $levels[$level]['review'] = array_values($levels[$level]['review']);
        }

        return $levels;
    }

    /**
     * What Sound Hunt offers (config/sound_hunt.php, App\Support\SoundHunt): the questions of each of its three levels, the level it starts a
     * child at, and whether the cards show the written word. It has no microphone and sends nothing to the speech checker.
     *
     * The child's own missed words (from their real readings) are used as targets first, and the starting level follows their step on the
     * reading path, or their usual kind of mistake when it is about first sounds, last sounds or the middle sound.
     *
     * @return array{startLevel: int, readsWords: bool, pictures: array<string, string>, levels: array<int, list<array<string, mixed>>>}
     */
    public function soundHunt(Learner $learner): array
    {
        $rung = ReadingLevel::rung($learner);
        $pattern = ErrorPatterns::mainPattern(ErrorPatterns::forLearner($learner));
        $own = app(WordBank::class)->practiceWords($learner)->map(fn ($w) => strtolower((string) $w))->all();

        $levels = [];
        foreach ([1, 2, 3] as $level) {
            $levels[$level] = SoundHunt::questions($level, $own);
        }

        return [
            'startLevel' => SoundHunt::startLevel($rung, $pattern),
            // Older phone builds still use this to decide whether cards show words. The website and newer builds show pictures, and the
            // words after the answer.
            'readsWords' => SoundHunt::readsWords($rung),
            'pictures' => SoundHunt::pictures(),
            'levels' => $levels,
        ];
    }

    /** The lowercase words of a sentence, with its punctuation taken off: what the speech checker is asked to listen for. */
    public static function wordsOf(string $text): array
    {
        $clean = preg_replace("/[^a-z' ]+/", ' ', strtolower($text));

        return array_values(array_filter(preg_split('/\s+/', (string) $clean) ?: [], fn ($w) => $w !== ''));
    }

    /**
     * Something the child read aloud into a game, checked by the same service that scores readings. Practice: nothing is saved
     * (no reading session, no word bank, no points) and what the child said is not kept.
     *
     * The answer is only ever "heard" or "again", never "wrong": speech recognition is weaker for young children, so a game must
     * not tell a child they are wrong when the machine may be. `matched` says, for each word asked, whether it was heard, so a
     * game can show the words that went well and ask for the rest again. A word the checker was unsure of is neither counted for
     * nor against. If the service cannot be reached the answer is "unavailable" and the game carries on without the speaking part.
     *
     * @param  list<string>  $words  what was asked, in order, lowercase
     * @param  'word'|'row'|'letters'|'sentence'  $kind
     * @return array{status: 'heard'|'again'|'unavailable', matched: list<bool>}
     */
    public function checkText(Learner $learner, array $words, string $kind, UploadedFile $audio, ReadingAiClient $readingAi): array
    {
        ['status' => $status, 'matched' => $matched] = $this->listen($learner, $words, $kind, $audio, $readingAi);

        return ['status' => $status, 'matched' => $matched];
    }

    /**
     * The check itself. `feedback` is the word by word result (empty when the recording could not be judged), for "My words",
     * which tells the child what was heard; the games are only ever told "heard" or "again".
     *
     * @param  list<string>  $words
     * @param  'word'|'row'|'letters'|'sentence'  $kind
     * @return array{status: 'heard'|'again'|'unavailable', matched: list<bool>, feedback: array<int, array<string, mixed>>}
     */
    public function listen(Learner $learner, array $words, string $kind, UploadedFile $audio, ReadingAiClient $readingAi): array
    {
        $none = array_fill(0, count($words), false);
        $grade = max(1, min(3, (int) substr((string) $learner->grade_level, 6)));

        // A throwaway, unsaved activity that only tells the service what it is listening to. Letters, rows of words and sentences
        // are graded as the first reading check grades them (their own content's grade, not the child's); a single word is one
        // word at the child's own grade, as before.
        [$type, $competency, $code, $level] = match ($kind) {
            'letters' => ['phonics', 'foundational_reading', 'EN2PWS-I-2', 1],
            'row' => ['phonics_reading', 'foundational_reading', 'RL1PWS-I-5', 1],
            'sentence' => ['sentence_reading', 'reading_fluency', 'RL1CAT-III-1', 1],
            default => ['word_reading', 'foundational_reading', [1 => 'RL1PWS-I-5', 2 => 'EN2PWS-I-3', 3 => 'EN3PWS-I-2'][$grade], $grade],
        };

        $activity = new Activity([
            'grade_level' => 'Grade '.$level,
            'competency' => $competency,
            'activity_type' => $type,
            'difficulty_tier' => 'Easy',
            'curriculum_code' => $code,
            'reference_text' => implode(' ', $words),
            'passage_text' => implode(' ', $words),
        ]);
        $activity->id = 0;

        try {
            $outcome = $readingAi->analyze($audio, $activity);
        } catch (ValidationException) {
            return ['status' => 'unavailable', 'matched' => $none, 'feedback' => []];
        }

        if ($outcome['unclear']) {
            return ['status' => 'again', 'matched' => $none, 'feedback' => []];
        }

        $feedback = NotSure::apply($outcome['result'])['accuracy']['word_feedback'] ?? [];

        // The words asked, in order, are every entry that is not an extra word the child said.
        $matched = [];
        $unsure = 0;
        foreach ($feedback as $entry) {
            if (($entry['status'] ?? null) === 'insertion') {
                continue;
            }
            $matched[] = ($entry['status'] ?? null) === 'correct';
            if (! empty($entry['unsure'])) {
                $unsure++;
            }
        }
        $matched = array_slice(array_pad($matched, count($words), false), 0, count($words));

        $right = count(array_filter($matched));
        // About two thirds of the words asked (config/practice_games.php), not counting the ones the checker was unsure of.
        $needed = max(1, (int) ceil((float) config('practice_games.heard_share') * max(1, count($words) - $unsure)));

        return ['status' => $right >= $needed ? 'heard' : 'again', 'matched' => $matched, 'feedback' => $feedback];
    }

    /**
     * One word the child said into a game (Balloon Pop). The same check as checkText, as a plain "heard", "again" or "unavailable".
     *
     * @return 'heard'|'again'|'unavailable'
     */
    public function checkWord(Learner $learner, string $word, UploadedFile $audio, ReadingAiClient $readingAi): string
    {
        return $this->checkText($learner, [$word], 'word', $audio, $readingAi)['status'];
    }

    /**
     * A game session ended. Records a game_plays row and returns the badges it just earned, for the "All done" screen. The
     * numbers come from the device, but all they can ever earn is a badge: no points, streak or level reads this table, so
     * there is nothing to gain by faking them.
     *
     * @param  array{level_reached: int, top_level_cleared: bool, had_perfect_round: bool, rounds: int}  $data
     * @return list<array{code: string, name: string, icon: string}>
     */
    public function finish(Learner $learner, string $game, array $data): array
    {
        abort_unless(in_array($game, GamePlay::GAMES, true), 404);

        GamePlay::create($data + ['learner_id' => $learner->id, 'game' => $game, 'played_at' => now()]);

        return collect(app(BadgeService::class)->sync($learner->fresh()))
            ->map(fn (array $badge) => [
                'code' => $badge['code'],
                'name' => $badge['name'],
                'icon' => config('badge_icons.icons.'.$badge['code'], config('badge_icons.fallback')),
            ])
            ->values()
            ->all();
    }
}
