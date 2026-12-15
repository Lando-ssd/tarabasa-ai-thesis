<?php

namespace App\Support;

/**
 * The Phil-IRI arithmetic the first reading check uses, in one place, so the check, the teacher's record, the parent's result
 * and the public How it works page cannot disagree. Every number comes from config/diagnostic.php (`check`).
 *
 * Phil-IRI Manual 2018 (DepEd), as read in the copy the owner sent:
 *  - Oral Reading Score = (words in the passage minus miscues) / words in the passage x 100 (p. 19, the Pedro example:
 *    65 words, 15 miscues, 76.9 percent).
 *  - Miscues that count (Table 4, p. 17 to 18): mispronunciation, omission, substitution, insertion, repetition, transposition,
 *    reversal, 1 each. Self-corrections are not counted, and a dialect variation is not an error. A speech checker can only
 *    tell three of them apart: a word read as another word (substitution or mispronunciation), a word left out (omission),
 *    a word added (insertion).
 *  - Reading speed = words in the passage x 60 / reading time in seconds (p. 19).
 *  - Comprehension Score = correct answers / questions x 100 (p. 20).
 *  - Levels (Table 7, p. 21): Independent 97 to 100 word reading and 80 to 100 comprehension; Instructional 90 to 96 and 59 to
 *    79; Frustration 89 and below and 58 and below.
 *  - Reading profile (Table 8, p. 21 to 22): the lower of the two levels.
 *
 * Ours: a score between two of Table 7's ranges (96.7, 89.5) takes the lower level, because it has not reached the next one;
 * words the checker did not hear clearly (NotSure) are left out of the words and of the miscues.
 */
class PhilIri
{
    public const ORDER = ['frustration' => 0, 'instructional' => 1, 'independent' => 2];

    /**
     * What a story reading's word feedback says, as Phil-IRI counts it.
     *
     * @param  list<array<string,mixed>>|null  $feedback  the scorer's word feedback after NotSure::apply
     * @return array{words:int, counted:int, notSure:int, substitution:int, omission:int, insertion:int, miscues:int}
     */
    public static function miscues(?array $feedback): array
    {
        $out = ['words' => 0, 'counted' => 0, 'notSure' => 0, 'substitution' => 0, 'omission' => 0, 'insertion' => 0, 'miscues' => 0];

        foreach ($feedback ?? [] as $entry) {
            $status = $entry['status'] ?? 'correct';

            if ($status === 'insertion') {
                $out['insertion']++;

                continue;
            }

            $out['words']++;

            if (! empty($entry['unsure'])) {
                $out['notSure']++;

                continue;
            }

            if ($status === 'substitution') {
                $out['substitution']++;
            } elseif ($status === 'deletion') {
                $out['omission']++;
            }
        }

        $out['counted'] = $out['words'] - $out['notSure'];
        $out['miscues'] = $out['substitution'] + $out['omission'] + $out['insertion'];

        return $out;
    }

    /** Oral Reading Score, rounded to one place as Phil-IRI writes it. Never below 0 (many added words could push it there). */
    public static function wordScore(int $words, int $miscues): float
    {
        if ($words <= 0) {
            return 0.0;
        }

        return round(max(0, $words - $miscues) / $words * 100, 1);
    }

    public static function comprehensionScore(int $correct, int $questions): ?float
    {
        return $questions > 0 ? round($correct / $questions * 100, 1) : null;
    }

    /** Words per minute, from the words in the story and the seconds the reading took. Null when the time is unknown. */
    public static function speed(int $words, ?float $seconds): ?int
    {
        return ($seconds !== null && $seconds > 0) ? (int) round($words * 60 / $seconds) : null;
    }

    /** Table 7 for word reading. */
    public static function wordBand(float $score): string
    {
        $line = config('diagnostic.check.word_reading');

        return match (true) {
            $score >= $line['independent'] => 'independent',
            $score >= $line['instructional'] => 'instructional',
            default => 'frustration',
        };
    }

    /** Table 7 for comprehension. */
    public static function comprehensionBand(float $score): string
    {
        $line = config('diagnostic.check.comprehension');

        return match (true) {
            $score >= $line['independent'] => 'independent',
            $score >= $line['instructional'] => 'instructional',
            default => 'frustration',
        };
    }

    /** Table 8: the lower of the two. When the questions were not asked (an older phone app), the word reading alone. */
    public static function profile(string $wordBand, ?string $comprehensionBand): string
    {
        if ($comprehensionBand === null) {
            return $wordBand;
        }

        return self::ORDER[$wordBand] <= self::ORDER[$comprehensionBand] ? $wordBand : $comprehensionBand;
    }

    /** How long the reading took, from the first spoken word's start to the last one's end. */
    public static function secondsFrom(?array $timestamps): ?float
    {
        $timestamps = array_values(array_filter($timestamps ?? [], fn ($t) => isset($t['start'], $t['end'])));

        if ($timestamps === []) {
            return null;
        }

        $seconds = (float) end($timestamps)['end'] - (float) $timestamps[0]['start'];

        return $seconds > 0 ? round($seconds, 1) : null;
    }

    public static function label(string $band): string
    {
        // The word a Teacher sees (config/reading_levels.php). The manual's own word for the third level is Frustration.
        return ReadingLevel::name($band);
    }
}
