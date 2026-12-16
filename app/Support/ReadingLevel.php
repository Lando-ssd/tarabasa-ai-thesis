<?php

namespace App\Support;

use App\Models\Learner;

/**
 * One reading-level language for three audiences (see the "Behind the screens" part of the
 * October 2026 revision preview):
 *
 * - The stored level stays Beginning / Developing / Proficient (mastery_level). Nothing in the
 *   database changes; the words shown are a display choice.
 * - Teachers see the Phil-IRI levels (DepEd Order 14, s. 2018): Non-reader, then the level the manual
 *   calls Frustration, then Instructional and Independent. Since December 2026 the third word on our
 *   screens is "Emerging" (config/reading_levels.php; the panel found the manual's word harsh for a
 *   child). The internal key stays 'frustration' and the numbers are unchanged. Parents and children never
 *   see these words. Non-reader is only for a child whose first check never got past letters. The
 *   word-reading bands for ONE reading are Independent 97% and above, Instructional 90 to 96%, and the
 *   manual's Frustration (our "Emerging") below 90%.
 * - A child sees a four step reading path that follows how the MATATAG curriculum teaches
 *   reading: letters, words, sentences, stories. It is a name for where they are, never a grade.
 *
 * The app's own adaptive steps (up at 90%, down below 70%) are a different rule from the Phil-IRI
 * bands and are left alone; the two are shown side by side, never claimed to be the same thing.
 */
class ReadingLevel
{
    public const STEPS = [
        1 => ['name' => 'Letter Explorer', 'skill' => 'Letters and Sounds', 'blurb' => 'Say the sounds of letters', 'code' => 'RL1PWS-I-1', 'codeText' => 'Grade 1 Reading and Literacy RL1PWS-I-1: produce the sound of each letter'],
        2 => ['name' => 'Word Builder', 'skill' => 'Sounding Out Words', 'blurb' => 'Sound out and read words', 'code' => 'RL1PWS-I-5', 'codeText' => 'Grade 1 Reading and Literacy RL1PWS-I-5: sound out words accurately'],
        3 => ['name' => 'Sentence Reader', 'skill' => 'Reading Sentences', 'blurb' => 'Read sentences with care', 'code' => 'RL1CAT-III-1', 'codeText' => 'Grade 1 Reading and Literacy RL1CAT-III-1: read sentences with speed, accuracy and expression'],
        4 => ['name' => 'Story Reader', 'skill' => 'Reading Stories', 'blurb' => 'Read stories and answer questions', 'code' => 'EN3CAT-I-1', 'codeText' => 'English Grade 3 EN3CAT-I-1 and EN3CAT-I-2: read with speed, accuracy and expression, and understand stories'],
    ];

    /** What each of the seven rungs reads, in plain words (teachers and parents; a child sees the four step names). */
    public const RUNG_LABELS = [0 => 'Letters', 1 => 'Words', 2 => 'Short sentences', 3 => 'Sentences', 4 => 'Short stories', 5 => 'Stories', 6 => 'Longer stories'];

    /** The three stored levels, as the ladder rungs each covers (the ladder is in config/diagnostic.php). */
    public const TIER_RUNGS = ['Beginning' => [0, 2], 'Developing' => [3, 4], 'Proficient' => [5, 6]];

    /** Bands from most to least support needed; also the order used to compare how far apart two learners are. */
    public const BAND_ORDER = ['non' => 0, 'frustration' => 1, 'instructional' => 2, 'independent' => 3];

    /** Where on the ladder (0 to 6) the child is. Children checked before the ladder existed get an estimate from their level. */
    public static function rung(Learner $learner): ?int
    {
        if ($learner->mastery_level === null) {
            return null;
        }

        if ($learner->reading_rung !== null) {
            return (int) $learner->reading_rung;
        }

        return ['Beginning' => 1, 'Developing' => 3, 'Proficient' => 5][$learner->mastery_level] ?? null;
    }

    /**
     * The rung to save when a child's stored level changes (a practice reading moved them up or
     * down a level), so the four step path keeps agreeing with the level. A child who moves up
     * lands on the lowest rung of the new level, one who moves down on the highest rung of the
     * new level; one whose level stayed the same keeps their rung. A child with no saved rung
     * (checked before the ladder existed) stays without one: their step is worked out from the
     * level, so it follows the level on its own.
     */
    public static function rungAfterLevelChange(Learner $learner, ?string $newLevel): ?int
    {
        if ($learner->reading_rung === null) {
            return null;
        }

        $range = self::TIER_RUNGS[$newLevel] ?? null;
        if ($range === null) {
            return (int) $learner->reading_rung;
        }

        return max($range[0], min($range[1], (int) $learner->reading_rung));
    }

    /** The child's step on the four step path, 1 to 4, or null before the first check. */
    public static function step(Learner $learner): ?int
    {
        $rung = self::rung($learner);

        return $rung === null ? null : self::stepForRung($rung);
    }

    /** The step (1 to 4) a ladder rung belongs to. */
    public static function stepForRung(int $rung): int
    {
        return match (true) {
            $rung <= 0 => 1,
            $rung === 1 => 2,
            $rung <= 3 => 3,
            default => 4,
        };
    }

    public static function stepNameForRung(int $rung): string
    {
        return self::STEPS[self::stepForRung($rung)]['name'];
    }

    /**
     * Where the child is for the purpose of choosing activities for them: the rung from the first reading check when
     * there is one; otherwise an estimate from the stored level (children checked before the ladder existed). Null when
     * nothing is known, which is every child who has not done the check: what a Parent says no longer places a child
     * (the panel's revision, December 2026).
     *
     * @return null|array{rung:int, source:'check'|'estimate', sourceText:string}
     */
    public static function readiness(Learner $learner): ?array
    {
        if ($learner->reading_rung !== null) {
            return ['rung' => (int) $learner->reading_rung, 'source' => 'check', 'sourceText' => 'from the first reading check'];
        }

        $estimate = self::rung($learner);

        return $estimate === null ? null : ['rung' => $estimate, 'source' => 'estimate', 'sourceText' => 'estimated from the reading level'];
    }

    public static function stepName(Learner $learner): string
    {
        $step = self::step($learner);

        return $step ? self::STEPS[$step]['name'] : 'New Reader';
    }

    /**
     * non | frustration | instructional | independent | unchecked
     *
     * A child checked with the first reading check of December 2026 or later has the level that check gave (reading_band),
     * worked out with Phil-IRI's tables on the story of the child's own grade (LearnerDiagnosticService). It stays until
     * practice moves the child to another rung; from then on it follows bandForGrade(). Children checked before keep the
     * older rule: the level from the stored mastery level.
     */
    public static function band(Learner $learner): string
    {
        if ($learner->reading_band !== null && isset(self::BAND_ORDER[$learner->reading_band])) {
            $rung = self::rung($learner);

            return $rung === null ? $learner->reading_band : self::bandAt($learner, $rung);
        }

        return match ($learner->mastery_level) {
            'Beginning' => self::rung($learner) === 0 ? 'non' : 'frustration',
            'Developing' => 'instructional',
            'Proficient' => 'independent',
            default => 'unchecked',
        };
    }

    /**
     * The level of a child who practises on $rung, compared with their own grade, the way Phil-IRI reads a learner's levels
     * (Phil-IRI Manual 2018, p. 10 to 11: the passage where a learner makes the most progress is their instructional level,
     * and the grade level passage decides the level that is reported). Rungs 4, 5 and 6 are the Grade 1, 2 and 3 stories
     * of the first check. Below the stories a child cannot yet read a Grade 1 story: letters or words is Non-reader (as the
     * first check says), sentences is Frustration. Used only after practice has moved a child away from where the first
     * check placed them; the rule is ours, built on Phil-IRI's.
     */
    public static function bandForGrade(int $rung, string $gradeLevel): string
    {
        if ($rung <= 1) {
            return 'non';
        }
        if ($rung <= 3) {
            return 'frustration';
        }

        $storyGrade = $rung - 3;
        $grade = max(1, (int) preg_replace('/\D/', '', $gradeLevel));

        return match (true) {
            $storyGrade > $grade => 'independent',
            $storyGrade === $grade => 'instructional',
            default => 'frustration',
        };
    }

    /**
     * The level this child's chip shows, or showed, on $rung. ONE rule for the chip, the "moved up" alert, the message after a
     * reading and the "level over time" line, so they cannot disagree. A child the first check placed (reading_band) is named by
     * their OWN grade: the check's level on the step it put them on, bandForGrade() anywhere else. A child checked before that
     * is named by the ladder step (bandForRung(), the same groups as the stored mastery levels in TIER_RUNGS).
     */
    public static function bandAt(Learner $learner, int $rung): string
    {
        if ($learner->reading_band === null || ! isset(self::BAND_ORDER[$learner->reading_band])) {
            return self::bandForRung($rung);
        }

        if ($learner->reading_band_rung === null || $rung === (int) $learner->reading_band_rung) {
            return $learner->reading_band;
        }

        return self::bandForGrade($rung, (string) $learner->grade_level);
    }

    /** The Phil-IRI band a ladder step belongs to: 0 Non-reader, 1 and 2 'frustration' (shown as Emerging), 3 and 4 Instructional, 5 and 6 Independent. */
    public static function bandForRung(int $rung): string
    {
        return match (true) {
            $rung <= 0 => 'non',
            $rung <= 2 => 'frustration',
            $rung <= 4 => 'instructional',
            default => 'independent',
        };
    }

    /** The word a Teacher sees for a band (config/reading_levels.php). The key stays the same in code and in the database. */
    public static function name(string $band): string
    {
        return (string) config('reading_levels.names.'.$band, $band);
    }

    public static function bandLabel(string $band): string
    {
        return match ($band) {
            'non', 'frustration' => self::name($band),
            'instructional', 'independent' => self::name($band).' level',
            default => 'Not checked yet',
        };
    }

    /** The short name used in counts and group headings. */
    public static function bandShort(string $band): string
    {
        return match ($band) {
            'non', 'frustration', 'instructional', 'independent' => self::name($band),
            default => 'Not checked',
        };
    }

    public static function bandClass(string $band): string
    {
        return ['non' => 'pl-non', 'frustration' => 'pl-frus', 'instructional' => 'pl-inst', 'independent' => 'pl-ind'][$band] ?? '';
    }

    /**
     * The three reading groups a class is split into automatically (guided reading at the
     * instructional level, small groups: MATATAG Key Stage 1 guidance). Non-reader and the level the
     * manual calls Frustration (our "Emerging") share the first group because both need the most support.
     * The subtitle of each group is groupSub(), so it follows config/reading_levels.php.
     */
    public const GROUPS = [
        'support' => ['title' => 'Needs most support'],
        'instructional' => ['title' => 'Instructional'],
        'independent' => ['title' => 'Independent'],
    ];

    /** The line under a group's title: which levels are in it. */
    public static function groupSub(string $group): string
    {
        return match ($group) {
            'support' => self::name('non').' and '.self::name('frustration'),
            'instructional' => 'Reads with some help',
            'independent' => 'Reads on their own',
            default => '',
        };
    }

    /** support | instructional | independent, or null for a learner whose first check is not done. */
    public static function groupOf(Learner $learner): ?string
    {
        return match (self::band($learner)) {
            'non', 'frustration' => 'support',
            'instructional' => 'instructional',
            'independent' => 'independent',
            default => null,
        };
    }

    /**
     * How many learners are at each level, in the order non, frustration, instructional,
     * independent (the thin bar on a class card).
     *
     * @param  iterable<Learner>  $learners
     * @return array{0:int,1:int,2:int,3:int}
     */
    public static function mix(iterable $learners): array
    {
        $mix = [0, 0, 0, 0];

        foreach ($learners as $learner) {
            $order = self::BAND_ORDER[self::band($learner)] ?? null;
            if ($order !== null) {
                $mix[$order]++;
            }
        }

        return $mix;
    }

    /**
     * Learners split into the three reading groups, each ordered by last name.
     *
     * @param  iterable<Learner>  $learners
     * @return array<string, \Illuminate\Support\Collection<int, Learner>>
     */
    public static function groups(iterable $learners): array
    {
        $groups = ['support' => collect(), 'instructional' => collect(), 'independent' => collect()];

        foreach ($learners as $learner) {
            $key = self::groupOf($learner);
            if ($key !== null) {
                $groups[$key]->push($learner);
            }
        }

        return array_map(fn ($g) => $g->sortBy(fn ($l) => mb_strtolower($l->last_name.' '.$l->first_name))->values(), $groups);
    }

    /**
     * Learners who read far from the rest of the class (two or more levels above or below the
     * class's middle level, in a class of at least three checked learners). Only a quiet
     * suggestion for the teacher, who decides: move the learner to another class, or give higher
     * (or easier) activities.
     *
     * @param  iterable<Learner>  $learners
     * @return array<int, array{direction: string, text: string}> keyed by learner id
     */
    public static function levelChecks(iterable $learners): array
    {
        $ordered = [];
        foreach ($learners as $learner) {
            $order = self::BAND_ORDER[self::band($learner)] ?? null;
            if ($order !== null) {
                $ordered[$learner->id] = $order;
            }
        }

        $flags = [];

        if (count($ordered) >= 3) {
            $sorted = array_values($ordered);
            sort($sorted);
            $median = $sorted[intdiv(count($sorted), 2)];

            foreach ($ordered as $id => $order) {
                if ($order - $median >= 2) {
                    $flags[$id] = ['direction' => 'above', 'text' => 'Reads well above most of this class.'];
                } elseif ($median - $order >= 2) {
                    $flags[$id] = ['direction' => 'below', 'text' => 'Reads well below most of this class.'];
                }
            }
        }

        return array_replace($flags, self::mixChecks($learners));
    }

    /**
     * Non-readers and readers should not share a class (ClassLevel::mixRefusal stops it when a child is added). A first
     * reading check taken after joining can still show a mix, so the smaller group is flagged for the Teacher to move. Only a
     * measured level counts: a Parent's description before the first check decides nothing.
     */
    private static function mixChecks(iterable $learners): array
    {
        $measured = collect($learners)->mapWithKeys(fn (Learner $l) => [$l->id => ClassLevel::bandOf($l)])->filter();
        $non = $measured->filter(fn (string $band) => $band === 'non')->keys()->all();
        $readers = $measured->filter(fn (string $band) => $band !== 'non')->keys()->all();

        if ($non === [] || $readers === []) {
            return [];
        }

        $moveNonReaders = count($non) <= count($readers);
        $flag = $moveNonReaders
            ? ['direction' => 'below', 'text' => 'Cannot read yet, but this class has readers. Move to a class of non-readers.']
            : ['direction' => 'above', 'text' => 'Can read, but this class is for non-readers. Move to a class of readers.'];

        return array_fill_keys($moveNonReaders ? $non : $readers, $flag);
    }

    /** Teacher and Parent facing summary of a learner's level. */
    public static function forAdult(Learner $learner): array
    {
        $band = self::band($learner);
        $step = self::step($learner);
        $skill = $step ? ['Letters', 'Words', 'Sentences', 'Stories'][$step - 1] : null;

        return [
            'band' => $band,
            'label' => self::bandLabel($band),
            'short' => self::bandShort($band),
            'class' => self::bandClass($band),
            'step' => $step ? "{$skill}, step {$step} of 4" : null,
        ];
    }

    /** The Phil-IRI band of ONE reading, from its word-reading accuracy. */
    public static function bandForAccuracy(?float $accuracy): ?string
    {
        if ($accuracy === null) {
            return null;
        }

        return match (true) {
            $accuracy >= 97 => 'independent',
            $accuracy >= 90 => 'instructional',
            default => 'frustration',
        };
    }

    /** The activity level (Easy / Medium / Hard) that suits a band. */
    public static function tierForBand(string $band): string
    {
        return match ($band) {
            'independent' => 'Hard',
            'instructional' => 'Medium',
            default => 'Easy',
        };
    }

    /**
     * After the stored level moved (up or down by a reading), keep the rung inside the new level's
     * range, so the path step the child sees always agrees with the level.
     */
    public static function syncRungToTier(Learner $learner): void
    {
        $range = self::TIER_RUNGS[$learner->mastery_level] ?? null;
        $rung = self::rung($learner);

        if ($range === null || $rung === null) {
            return;
        }

        $learner->reading_rung = max($range[0], min($range[1], $rung));
    }
}
