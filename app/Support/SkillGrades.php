<?php

namespace App\Support;

/**
 * Which skill each grade may ask the AI to write (the panel's note of 2026-12-05, as a school really works): Grade 1 builds
 * Foundational Reading only, Grade 2 adds Reading Fluency, Grade 3 adds Reading Comprehension. The numbers are
 * `from_grade` in config/activity_competencies.php. One place, used by the Generate window, the phone app's options and the
 * server's check, so the three cannot disagree. Activities written before the rule are not touched.
 *
 * Also the short line under each level of the Generate window: the kind of words the generator writes for that grade and level
 * (config/activity_levels.php `shapes`).
 */
class SkillGrades
{
    public static function from(string $competency): int
    {
        return (int) config("activity_competencies.competencies.{$competency}.from_grade", 1);
    }

    public static function allows(int $grade, string $competency): bool
    {
        return $grade >= self::from($competency);
    }

    /** Why this grade may not ask for this skill, or null. */
    public static function refusal(string $gradeLevel, string $competency): ?string
    {
        $grade = (int) substr($gradeLevel, 6);
        $label = config("activity_competencies.competencies.{$competency}.label");

        if ($label === null || self::allows($grade, $competency)) {
            return null;
        }

        return "{$label} starts in Grade ".self::from($competency).'.';
    }

    /** The three level lines (Easy, Medium, Hard) for a grade and activity type, or null when there is none. */
    public static function shapes(int $grade, string $type): ?array
    {
        $lines = config("activity_levels.shapes.{$grade}");
        $list = in_array($type, config('activity_levels.list_types'), true);

        if (! $lines || ($grade === 1 && ! $list) || ($grade > 1 && $type === 'sight_word_reading')) {
            return null;
        }

        return $lines;
    }

    /** Every grade and activity type's lines, for the website window and the phone app: [grade][type] => [easy, medium, hard]. */
    public static function shapeMap(): array
    {
        $types = array_keys(config('activity_competencies.activity_type_labels'));
        $map = [];

        foreach ([1, 2, 3] as $grade) {
            foreach ($types as $type) {
                if ($lines = self::shapes($grade, $type)) {
                    $map[$grade][$type] = $lines;
                }
            }
        }

        return $map;
    }

    /**
     * A Grade 1 word list may hold only 3 letter words a child can sound out (consonant, short vowel, consonant, not ending in h,
     * q, r, w or y) and not the five that are spelled like one but read otherwise: the generator refuses anything else
     * (gemini_activity_gen main.py, _CVC_RE and IRREGULAR_CVC_WORDS), so nothing else is asked of it.
     */
    public static function gradeOneWord(string $word): bool
    {
        $word = mb_strtolower(trim($word));

        return (bool) preg_match('/^[b-df-hj-np-tv-z][aeiou][bcdfgjklmnpstvxz]$/', $word)
            && ! in_array($word, config('activity_levels.grade1_irregular'), true);
    }
}
