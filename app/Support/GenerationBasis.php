<?php

namespace App\Support;

use App\Models\PracticeTopic;
use App\Models\SchoolClass;
use Illuminate\Support\Str;

/**
 * What a class's own readings say about the activities it needs: the basis of "write it for my class".
 *
 * The activity generator knows nothing about the children. It takes a grade, a skill, an activity type and
 * one free text field (`teacher_notes`). This reads what the app already knows about a class (the step on
 * the reading path each child is on, the kinds of mistakes they repeat, the words several of them missed,
 * the topics they like) and turns it into two things:
 *
 *  - `lines`: plain sentences the Teacher reads BEFORE pressing Generate, and later on each activity
 *    ("Written for Sampaguita because..."), so nothing about the class is hidden or taken on trust;
 *  - `note`: a short instruction for the generator's `teacher_notes`, built from the same facts;
 *  - `facts`: the same findings as short label and value pairs, for the Generate window (few words, owner 2026-12-05).
 *
 * It is rules over real data, not a trained model (the project has no dataset of children's readings to
 * train one on), and it says so: every line names a count of real learners, and a thing is only said about
 * the class when at least MIN_SHARED children show it, so one child's habit is never presented as the class's.
 * The same rules the rest of the app uses make the facts (ReadingLevel for the step, ErrorPatterns for the
 * mistakes, ActivityFit's limits for how long a text suits), so this cannot disagree with the alerts or the
 * "can this child read it?" checks.
 */
class GenerationBasis
{
    /** Children who must show the same thing before it counts as the class's. */
    public const MIN_SHARED = 2;

    /** The most the note may take of the generator's 1000 character notes field, leaving room for the Teacher's own words. */
    private const NOTE_LIMIT = 560;

    /** The activity types that are lists of words, where the syllable method's two-syllable words fit. */
    private const SYLLABLE_TYPES = ['word_reading', 'phonics_reading'];

    /**
     * @return array{
     *   className: string, grade: string, learners: int, withReadings: int, enough: bool,
     *   lines: list<string>, note: ?string, facts: list<array{k: string, v: string}>
     * }
     */
    public static function forClass(SchoolClass $class, ?string $activityType = null): array
    {
        $learners = $class->learners()->get();
        $total = $learners->count();

        $base = ['className' => $class->name, 'grade' => $class->grade_level, 'learners' => $total, 'withReadings' => 0, 'enough' => false, 'lines' => [], 'note' => null, 'facts' => []];

        if ($total === 0) {
            $base['lines'] = ['This class has no learners yet, so there is nothing to base the activities on.'];
            $base['facts'] = [['k' => 'Learners', 'v' => 'None yet']];

            return $base;
        }

        $lines = [];
        $note = [];
        $facts = [];
        // Grade 1 writes word lists only, and the generator lets them hold only 3 letter words (SkillGrades::gradeOneWord).
        $gradeOne = $class->grade_level === 'Grade 1';

        // The step on the reading path each child is on (the first reading check, or what the parent said
        // before there is a check): the same answer ActivityFit uses when it decides a text is too long.
        $rungs = $learners->map(fn ($l) => ReadingLevel::readiness($l)['rung'] ?? null)->filter(fn ($r) => $r !== null)->sort()->values();

        // Each child's own mistake profile, the one way every screen works it out.
        $profiles = $learners->map(fn ($l) => ErrorPatterns::forLearner($l));
        $withReadings = $profiles->filter(fn ($p) => $p['readings'] > 0)->count();
        $base['withReadings'] = $withReadings;

        // Mistake kinds that several different children repeat: how many children have each as their main pattern.
        $kinds = [];
        foreach ($profiles as $profile) {
            $key = ErrorPatterns::mainPattern($profile);
            if ($key !== null) {
                $kinds[$key] = ($kinds[$key] ?? 0) + 1;
            }
        }
        arsort($kinds);

        $lines[] = $withReadings === 0
            ? "{$total} ".Str::plural('learner', $total).' in the class, none with a practice reading yet.'
            : "{$total} ".Str::plural('learner', $total).' in the class, '.$withReadings.' with practice readings so far.';
        $facts[] = ['k' => 'Readings', 'v' => $withReadings === 0 ? 'None yet' : "{$withReadings} of {$total} learners"];

        if ($rungs->isNotEmpty()) {
            $median = (int) $rungs[intdiv($rungs->count() - 1, 2)];
            [$comfortable, $stretch] = ActivityFit::limits($median);
            $label = ReadingLevel::RUNG_LABELS[$median] ?? 'Words';
            $same = $rungs->filter(fn ($r) => $r === $median)->count();

            $lines[] = "Most read at the {$label} step ({$same} of {$rungs->count()} with a known step). About {$comfortable} words is comfortable for that step and up to {$stretch} is a stretch.";
            $facts[] = ['k' => 'Most at', 'v' => "{$label} step"];
            // What suits the step, in the words a reading teacher would use for it.
            $suits = match (true) {
                $median <= 0 => 'use single letters or very short words that are easy to say, and no sentences',
                $median === 1 => 'use short words that are easy to sound out',
                default => 'use simple familiar words and short, plain sentences',
            };
            $note[] = "Most children in this class read at the {$label} step, so {$suits}.";

            $groups = self::levelGroups($activityType, $class->grade_level, $median, $comfortable, $stretch);
            if ($groups !== null) {
                $lines[] = self::levelsSuit($groups);
                foreach (['suit' => 'Fits', 'stretch' => 'A stretch', 'long' => 'Too long'] as $key => $k) {
                    if ($groups[$key]) {
                        $facts[] = ['k' => $k, 'v' => implode(', ', $groups[$key])];
                    }
                }
            }

            // The syllable method (config/syllable_method.php): for word lists at a step that has a word level, or when several
            // children read longer words in pieces, the writer is asked for two-syllable words that split cleanly.
            $sharesSyllables = ($kinds['syllables'] ?? 0) >= self::MIN_SHARED;
            $syllableNote = SyllableMethod::writerNote($median);
            // Not for Grade 1: its word lists may hold only 3 letter words, so the generator would refuse two-syllable ones.
            if (! $gradeOne && $syllableNote !== null && ($sharesSyllables || in_array($activityType, self::SYLLABLE_TYPES, true))) {
                $level = SyllableMethod::levelForRung($median);
                $shape = config("syllable_method.levels.{$level}.pattern");
                $first = SyllableMethod::words($level)[0];
                $lines[] = "Syllable method (RL1PA-I-2, RL1PWS-I-5): word lists use two-syllable words that split cleanly ({$shape}), for example {$first['word']} ({$first['parts'][0]}-{$first['parts'][1]}). The learner hears and repeats each part, splits the word, joins it, then reads it in a sentence.";
                $note[] = $syllableNote;
                $facts[] = ['k' => 'Words', 'v' => "In syllables, like {$first['parts'][0]}-{$first['parts'][1]}"];
            }
        }

        // Mistake kinds that several different children repeat (counted above, with the step).
        // In Grade 1, "longer words in pieces" is left out: the words it asks for are longer than Grade 1 lists may be.
        $kindsToSay = array_filter($kinds, fn ($n, $key) => $n >= self::MIN_SHARED && ! ($gradeOne && $key === 'syllables'), ARRAY_FILTER_USE_BOTH);
        $mistakes = [];
        foreach (array_slice($kindsToSay, 0, 2, true) as $key => $count) {
            $category = ErrorPatterns::CATEGORIES[$key];
            $lines[] = "{$count} learners {$category['teacher']}.";
            $note[] = "Several children {$category['teacher']}: include words that practise this ({$category['label']}).";
            $mistakes[] = "{$category['label']} ({$count})";
        }
        if ($mistakes !== []) {
            $facts[] = ['k' => 'Mistakes', 'v' => implode(', ', $mistakes)];
        }

        // Words that several children missed.
        $missed = [];
        foreach ($profiles as $profile) {
            foreach (array_keys($profile['missedWords']) as $word) {
                $missed[$word] = ($missed[$word] ?? 0) + 1;
            }
        }
        arsort($missed);
        // Grade 1 lists may hold only 3 letter words a child can sound out, so only those missed words are sent (and said).
        $shared = array_slice(array_keys(array_filter($missed, fn ($n, $word) => $n >= self::MIN_SHARED && (! $gradeOne || SkillGrades::gradeOneWord((string) $word)), ARRAY_FILTER_USE_BOTH)), 0, 6);
        if ($shared !== []) {
            $lines[] = 'Words several learners missed: '.implode(', ', $shared).'.';
            $facts[] = ['k' => 'Missed', 'v' => implode(', ', $shared)];
            $note[] = 'Words the children missed and should meet again: '.implode(', ', $shared).'.';
        }

        // Topics the parents said their children like (the list the Admin keeps, App\Models\PracticeTopic).
        $topicNames = PracticeTopic::options();
        $topics = [];
        foreach ($learners as $learner) {
            foreach ((array) $learner->interests as $key) {
                if (isset($topicNames[$key])) {
                    $topics[$key] = ($topics[$key] ?? 0) + 1;
                }
            }
        }
        arsort($topics);
        $liked = array_slice(array_keys(array_filter($topics, fn ($n) => $n >= self::MIN_SHARED)), 0, 3);
        if ($liked !== []) {
            $names = array_map(fn ($k) => mb_strtolower($topicNames[$k]), $liked);
            $lines[] = 'Topics they like: '.implode(', ', $names).'.';
            $facts[] = ['k' => 'Likes', 'v' => implode(', ', $names)];
            $note[] = 'Topics the children like: '.implode(', ', $names).'.';
        }

        $base['lines'] = $lines;
        $base['facts'] = $facts;
        // Only the step, the mistakes, the words and the topics are worth sending. A class where none of them was found
        // would send nothing the generator does not already know, so the request goes out as a plain one.
        $base['enough'] = $note !== [];
        $base['note'] = $note === [] ? null : self::fitNote('From this class\'s real readings:', $note);

        return $base;
    }

    /**
     * The note for the generator: the lead-in, then as many of the sentences as fit in NOTE_LIMIT, in the order of importance. A
     * sentence that does not fit is left out whole (a later, shorter one may still fit), never cut off in the middle of a word.
     *
     * @param  list<string>  $sentences
     */
    private static function fitNote(string $lead, array $sentences): string
    {
        $out = $lead;

        foreach ($sentences as $sentence) {
            if (strlen($out) + 1 + strlen($sentence) <= self::NOTE_LIMIT) {
                $out .= ' '.$sentence;
            }
        }

        // Even the first sentence did not fit: send it trimmed rather than send nothing.
        return $out === $lead ? Str::limit($lead.' '.$sentences[0], self::NOTE_LIMIT, '') : $out;
    }

    /**
     * Which of the three levels a class's step can read, from the usual word range of each level for this grade and type.
     * Said to the Teacher only: it helps choose how many of each level to ask for, and is not sent to the generator, which
     * has its own word ranges per level.
     */
    /**
     * Which levels of this activity type suit the class's step, are a stretch, or are too long.
     *
     * @return array{suit: list<string>, stretch: list<string>, long: list<string>}|null
     */
    private static function levelGroups(?string $type, string $grade, int $rung, int $comfortable, int $stretch): ?array
    {
        $bands = config('activity_levels.bands')[$type] ?? null;
        $gradeNo = (int) substr($grade, 6);
        $perGrade = $bands[$gradeNo] ?? null;

        if ($perGrade === null) {
            return null;
        }

        $weight = in_array($rung, config('activity_fit.connected_text_rungs'), true) && in_array($type, config('activity_fit.connected_text_types'), true)
            ? (float) config('activity_fit.connected_text_weight') : 1.0;

        $groups = ['suit' => [], 'stretch' => [], 'long' => []];
        foreach (config('activity_levels.tiers') as $tier) {
            $top = $perGrade[strtolower($tier)][1] * $weight;
            $groups[match (true) {
                $top <= $comfortable => 'suit',
                $top <= $stretch => 'stretch',
                default => 'long',
            }][] = $tier;
        }

        return $groups;
    }

    /** @param  array{suit: list<string>, stretch: list<string>, long: list<string>}  $groups */
    private static function levelsSuit(array $groups): string
    {
        $parts = [];
        if ($groups['suit']) {
            $parts[] = 'suits most of the class: '.implode(' and ', $groups['suit']);
        }
        if ($groups['stretch']) {
            $parts[] = 'a stretch: '.implode(' and ', $groups['stretch']);
        }
        if ($groups['long']) {
            $parts[] = 'likely too long for many: '.implode(' and ', $groups['long']);
        }

        return 'For this activity type, '.implode('; ', $parts).'.';
    }

    /**
     * The notes sent to the generator: the Teacher's own words first, then what the class's readings say, then the
     * Teacher's earlier re-leveling, each trimmed to what is left of the generator's 1000 characters.
     *
     * @param  list<?string>  $parts
     */
    public static function composeNotes(array $parts, int $limit = 1000): ?string
    {
        $out = '';

        foreach ($parts as $part) {
            $part = trim((string) $part);
            if ($part === '') {
                continue;
            }

            $room = $limit - strlen($out) - ($out === '' ? 0 : 1);
            if ($room < 40) {
                break;
            }

            $out .= ($out === '' ? '' : "\n").Str::limit($part, $room, '');
        }

        return $out === '' ? null : $out;
    }
}
