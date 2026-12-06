<?php

namespace App\Support;

use App\Http\Controllers\LearnerController;
use App\Models\Learner;
use App\Services\ReadingProgression;

/**
 * What a Teacher is shown about a learner who joins their class: what the Parent shared when adding the child (what helps
 * them, what they like), where the first reading check put them, and what suits them now. It is read only and made of data the app already holds; it
 * never changes anything. The point is that a teacher who has just been given a new child starts with an idea of how
 * they read, instead of with a blank page.
 *
 * Since December 2026 the Parent no longer describes how the child reads: the level comes only from the check.
 */
class LearnerProfile
{
    /**
     * @return array{
     *   stage: ?string, language: ?string, supports: list<string>, interests: list<string>,
     *   answers: list<array{question:string, answer:string}>,
     *   check: array{done:bool, step:?string, band:?string, level:?string},
     *   startsAt: ?string, mismatch: ?string,
     *   bestFit: array{step:string, skill:string, code:string, words:string, level:string, advice:string}
     * }
     */
    public static function forTeacher(Learner $learner): array
    {
        $supports = array_values(array_filter(array_map(fn ($k) => LearnerController::SUPPORTS[$k] ?? null, (array) $learner->supports)));
        $interests = array_values(array_filter(array_map(fn ($k) => LearnerController::INTERESTS[$k] ?? null, (array) $learner->interests)));

        $checkDone = $learner->mastery_level !== null && ($learner->reading_rung !== null
            || $learner->readingSessions()->where('session_type', 'Diagnostic')->exists());

        $readiness = ReadingLevel::readiness($learner);
        $band = $checkDone ? ReadingLevel::band($learner) : null;
        $profile = ErrorPatterns::forLearner($learner);

        return [
            // The Parent no longer describes the child's reading (December 2026): the level comes only from the check. The keys
            // stay, empty, for phone apps built before that.
            'stage' => null,
            'language' => $learner->home_language,
            'supports' => $supports,
            'interests' => $interests,
            'answers' => [],
            'check' => [
                'done' => $checkDone,
                'step' => $checkDone ? ReadingLevel::stepName($learner) : null,
                'band' => $band ? ReadingLevel::bandLabel($band) : null,
                'level' => $checkDone ? $learner->mastery_level : null,
            ],
            'startsAt' => null,
            'mismatch' => null,
            'bestFit' => self::bestFit($learner, $readiness),
            'teach' => self::teach($learner, $readiness),
            'pattern' => self::pattern($learner, $profile),
            'syllables' => self::syllables($readiness, ErrorPatterns::mainPattern($profile) === 'syllables'),
            'progress' => $checkDone || $learner->reading_rung !== null ? app(ReadingProgression::class)->progress($learner) : null,
        ];
    }

    /**
     * The kind of mistake the child keeps making across their recent readings (ErrorPatterns), in a teacher's words with
     * one thing to try and the curriculum competency it practises. Null when there is not enough evidence: a few
     * mistakes are not a pattern, and nothing is invented.
     *
     * @return null|array{says:string, tip:string, code:string, codeText:string, early:bool, examples:list<string>, readings:int}
     */
    private static function pattern(Learner $learner, array $profile): ?array
    {
        $main = ErrorPatterns::mainPattern($profile);

        if ($main === null) {
            return null;
        }

        $category = ErrorPatterns::CATEGORIES[$main];

        return [
            'says' => $category['teacher'],
            'tip' => $category['tip'],
            'code' => $category['code'],
            'codeText' => $category['codeText'],
            'early' => $profile['early'],
            'examples' => $profile['top'][0]['examples'] ?? [],
            'readings' => $profile['readings'],
        ];
    }

    /**
     * The syllable routine for the child's step (config/syllable_method.php): the word level that suits the step, the four steps
     * with one real word, and the words to use. Null for a child on the Letters step, who has not met words yet and only claps the
     * parts of spoken words (a teaching move on that step). `suggested` is true when the child's readings show they read longer
     * words in pieces, which is the pattern this routine is for.
     *
     * @param  null|array{rung:int, source:string, sourceText:string}  $readiness
     * @return null|array{level:int, name:string, pattern:string, note:string, word:string, parts:string, routine:list<array{step:int,name:string,text:string,scored:bool}>, words:list<string>, suggested:bool, codes:array, basis:string}
     */
    private static function syllables(?array $readiness, bool $suggested): ?array
    {
        $level = SyllableMethod::levelForRung($readiness['rung'] ?? null);
        if ($level === null) {
            return null;
        }

        $def = config("syllable_method.levels.{$level}");
        $words = SyllableMethod::words($level);
        $first = collect($words)->firstWhere('starter', true) ?? $words[0];

        return [
            'level' => $level,
            'name' => $def['name'],
            'pattern' => $def['pattern'],
            'note' => $def['note'],
            'word' => $first['word'],
            'parts' => SyllableMethod::segmented($first['parts']),
            'routine' => SyllableMethod::routine($first),
            'words' => array_map(fn (array $w) => $w['word'].' ('.SyllableMethod::segmented($w['parts']).')', array_slice($words, 0, 8)),
            'suggested' => $suggested,
            'codes' => config('syllable_method.codes'),
            'basis' => 'MATATAG Grade 1 Reading and Literacy guide: explicit and systematic instruction, and the Gradual Release of Responsibility (the teacher says it, then together, then the child alone). Closed syllables come first in English because open syllables change (ba-by, ba-nana); that order is the team\'s choice, as no study was found that proves it. A child on the Words step or higher can play these four steps as the game Syllable Steps on the Games page (website).',
        ];
    }

    /**
     * How to teach at the child's step, from config/teaching_path.php, with the "ready for the next step" line written from
     * the same numbers the app counts (config/progression.php), so what the teacher reads is what is being measured.
     *
     * @param  null|array{rung:int, source:string, sourceText:string}  $readiness
     * @return array{element:string, focus:string, moves:list<string>, ready:string, watch:string, basis:string}
     */
    private static function teach(Learner $learner, ?array $readiness): array
    {
        $rung = $readiness['rung'] ?? 2;
        $path = config("teaching_path.rungs.{$rung}");
        $min = config("progression.min_words.{$rung}");

        $ready = $path['ready'] ?? sprintf(
            'Reads %d words or more at %d percent or better, %d times, in at least %d different activities. One reading is never enough to move a child.',
            $min,
            config('progression.up_accuracy'),
            config('progression.up_readings'),
            config('progression.up_distinct_activities'),
        );

        return [
            'element' => $path['element'],
            'focus' => $path['focus'],
            'moves' => $path['moves'],
            'ready' => $ready,
            'watch' => $path['watch'],
            'basis' => config('teaching_path.basis'),
        ];
    }

    /**
     * What suits the child now, in the MATATAG order of learning to read (letter names, sounding out words, sentences,
     * stories), and how long an activity can be before it is too much. The words come from the same limits that stop an
     * activity that is too long from being assigned (config/activity_fit.php).
     *
     * @param  null|array{rung:int, source:string, sourceText:string}  $readiness
     */
    private static function bestFit(Learner $learner, ?array $readiness): array
    {
        $rung = $readiness['rung'] ?? 2;
        $stepNo = ReadingLevel::stepForRung($rung);
        $step = ReadingLevel::STEPS[$stepNo];
        [$comfortable, $stretch] = ActivityFit::limits($rung);

        $level = match (true) {
            $rung <= 2 => 'Easy',
            $rung <= 4 => 'Medium',
            default => 'Hard',
        };

        $advice = match ($stepNo) {
            1 => 'Start with the names and sounds of letters, then very short word lists. Say the letters aloud together before the child reads alone.',
            2 => 'Short lists of simple words to sound out. Read the first one together, then let the child try.',
            3 => 'Short sentences of familiar words, read twice: once with you, once alone.',
            default => 'Short stories, and a question or two about what happened.',
        };

        return [
            'step' => $step['name'],
            'skill' => $step['skill'],
            'code' => $step['code'],
            'words' => "about {$comfortable} words at a time is comfortable; up to {$stretch} is a stretch",
            'level' => $level,
            'advice' => $advice,
        ];
    }
}
