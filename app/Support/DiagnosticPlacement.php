<?php

namespace App\Support;

use App\Models\Activity;
use App\Models\Learner;

/**
 * The ladder of seven rungs the reading path is built on (config/diagnostic.php), which rung an activity belongs to, and how a
 * rung is turned into the app's level and a starting score for the recommender. Where a child starts is decided by the first
 * reading check alone (LearnerDiagnosticService); what a Parent said no longer places a child (December 2026).
 */
class DiagnosticPlacement
{
    public const LETTERS = 'letters';

    /**
     * @return list<string> Every rung key, lowest first.
     */
    public static function ladder(): array
    {
        return array_keys(config('diagnostic.ladder'));
    }

    /**
     * The rung an activity belongs to. Items from the curated bank say so themselves
     * (check_rung). Items made before the bank existed (a check that was already running,
     * or old readings) were generated: they are matched by grade, competency, type and level
     * where that fits a rung, and otherwise keep their plain easy/medium/hard tier name.
     */
    public static function rungOf(Activity $activity): string
    {
        if ($activity->check_rung) {
            return $activity->check_rung;
        }

        if ($activity->isLetterCheck()) {
            return self::LETTERS;
        }

        $grade = (int) substr((string) $activity->grade_level, 6);
        $tier = strtolower((string) $activity->difficulty_tier);

        foreach (config('diagnostic.ladder') as $key => $rung) {
            if (($rung['kind'] ?? null) === 'bank'
                && $rung['grade'] === $grade
                && $rung['competency'] === $activity->competency
                && $rung['activity_type'] === $activity->activity_type
                && $rung['tier'] === $tier) {
                return $key;
            }
        }

        return $tier;
    }

    /** The app's level (Beginning / Developing / Proficient) for a rung. */
    public static function masteryOf(string $rung): string
    {
        return config("diagnostic.ladder.{$rung}.mastery")
            ?? config("diagnostic.legacy_tiers.{$rung}.mastery")
            ?? 'Developing';
    }

    /**
     * A 0 to 100 starting score in the adaptive recommender's own scale for a
     * child who landed on $rung with $accuracy percent right there: inside the
     * rung's own slice of the recommender's bands, and higher the better they
     * did there.
     */
    public static function score(string $rung, float $accuracy): float
    {
        [$low, $high] = config("diagnostic.ladder.{$rung}.band")
            ?? config("diagnostic.legacy_tiers.{$rung}.band")
            ?? [60, 84];

        $share = max(0.0, min(100.0, $accuracy)) / 100;

        return round($low + ($high - $low) * $share, 2);
    }
}
