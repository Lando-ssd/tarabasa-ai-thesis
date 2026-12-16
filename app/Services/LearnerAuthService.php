<?php

namespace App\Services;

use App\Models\Activity;
use App\Models\ActivityAssignment;
use App\Models\Learner;
use App\Models\Notification;
use App\Models\OpenRepositoryListing;
use App\Support\ActivityFit;
use App\Support\ErrorPatterns;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * The real credential-check/throttle logic behind Learner login, and the
 * real "what should I read?" picker resolution (Teacher-assigned +
 * repository-unlocked + Adaptive_Recommendator's pick) — extracted out of
 * LearnerAuthController so the exact same logic backs both the web
 * session-cookie login and the mobile Sanctum-token login, and both the
 * web Blade picker and the mobile JSON picker. See docs/HISTORY.md's "Mobile
 * API layer" entry.
 */
class LearnerAuthService
{
    /**
     * No password, no email, just learnerCode + a 4-digit PIN. A 4-digit
     * PIN has only 10,000 combinations, so this is throttled far more
     * aggressively than the adult login: 5 wrong attempts locks out for
     * 15 minutes. An unknown code and a real code with a wrong PIN are
     * throttled and answered identically (and take about as long), so neither
     * the error nor the lockout may reveal whether the code itself exists.
     *
     * The count of wrong tries belongs to the code, the address AND the PIN
     * that is set at that moment. So when a guardian makes a new PIN
     * (LearnerPinService) the child starts again with a clean count and is
     * not left locked out of the PIN they were just given.
     *
     * When a real child reaches the lock, their guardians are told once, with
     * the way out (a new PIN). Throws the same ValidationException shape either
     * channel already renders correctly (Blade re-shows the form with the error;
     * Laravel's JSON exception rendering, already forced for api/* requests,
     * turns it into a real 422 with the same message).
     */
    public function authenticate(string $rawCode, string $pin, string $ip): Learner
    {
        $code = \App\Support\LearnerCode::normalize($rawCode);
        $learner = Learner::where('learner_code', $code)->first();
        $pinStamp = substr(sha1((string) $learner?->pin), 0, 8);
        $throttleKey = 'learner-login:'.$code.'|'.$ip.'|'.$pinStamp;
        // The same child from ANY address: the address in the key above can be made up (config/sign_in.php).
        $accountKey = 'learner-login-any:'.$code.'|'.$pinStamp;
        $any = config('sign_in.child');

        $lockedKey = match (true) {
            RateLimiter::tooManyAttempts($accountKey, $any['tries']) => $accountKey,
            RateLimiter::tooManyAttempts($throttleKey, 5) => $throttleKey,
            default => null,
        };

        if ($lockedKey !== null) {
            $minutes = (int) ceil(RateLimiter::availableIn($lockedKey) / 60);

            throw ValidationException::withMessages([
                'pin' => "Too many attempts. Ask your grown-up for a new PIN, or try again in {$minutes} minute".($minutes === 1 ? '' : 's').'.',
            ]);
        }

        // A code that does not exist still does the same amount of hashing work as one that does.
        $matches = Hash::check($pin, $learner?->pin ?? Hash::make(bin2hex(random_bytes(8))));

        if (! $learner || ! $matches) {
            RateLimiter::hit($throttleKey, 900);
            RateLimiter::hit($accountKey, $any['seconds']);

            if ($learner && RateLimiter::tooManyAttempts($accountKey, $any['tries'])) {
                $this->tellGuardiansAboutTheLock($learner, "Many wrong PINs were typed for {$learner->first_name}, so sign in is locked for 15 minutes. If this was not {$learner->first_name}, or the PIN is forgotten, you can make a new one: Children, then New PIN.");
            } elseif ($learner && RateLimiter::tooManyAttempts($throttleKey, 5)) {
                $this->tellGuardiansAboutTheLock($learner, "{$learner->first_name} tried the wrong PIN 5 times and is locked out for 15 minutes. If {$learner->first_name} forgot it, you can make a new one: Children, then New PIN.");
            }

            throw ValidationException::withMessages([
                'pin' => 'Incorrect code or PIN.',
            ]);
        }

        RateLimiter::clear($throttleKey);
        RateLimiter::clear($accountKey);

        // Said only after the code and PIN were right, so it tells a stranger nothing. The family restores the profile (ArchiveService).
        if ($learner->isArchived()) {
            throw ValidationException::withMessages(['pin' => 'This profile is archived. Ask your grown-up to restore it.']);
        }

        return $learner;
    }

    /** Once per lock: a locked child may just have forgotten the PIN, and the guardian is the only one who can fix that. */
    private function tellGuardiansAboutTheLock(Learner $learner, string $message): void
    {
        if (! Cache::add('pin-lock-notified:'.$learner->id, 1, 900)) {
            return;
        }

        Notification::notifyForLearner($learner, Notification::TYPE_PIN_LOCKED, $message, includeTeacher: false);
    }

    /**
     * Delegates to LearnerDiagnosticService, which owns both the
     * diagnostic's in-progress cache state AND its ReadingSession records
     * — the only place that can correctly tell "genuinely finished" apart
     * from "started but not done yet." See that method's own doc comment
     * for a real bug this fixed.
     */
    public function hasCompletedDiagnostic(Learner $learner): bool
    {
        return app(LearnerDiagnosticService::class)->hasGenuinelyCompletedDiagnostic($learner);
    }

    /**
     * Learner Actor Prompt Step 3: gather what a Teacher gave this Learner (directly, to
     * their class or reading group, or to a focus group their class carries) plus any
     * Open-Repository-unlocked Activities. All sources are shown together: the same rule the
     * access check uses (ActivityAssignment::reachingLearner), so a child is never shown less
     * than they may open. (This used to stop at the first source that had anything, which hid a
     * class activity from a child who also had a direct one.) Returns a plain
     * Collection of ['activity' => Activity, 'source' => string] — the
     * same shape both the Blade picker and the JSON picker render from.
     */
    public function findActivityOptions(Learner $learner): Collection
    {
        $assignmentIds = ActivityAssignment::reachingLearner($learner)->pluck('activity_id')->unique();

        $assignedActivities = Activity::whereIn('id', $assignmentIds)
            ->where('status', 'Approved')
            ->get();

        $unlockedListingActivityIds = OpenRepositoryListing::whereHas(
            'unlocks',
            fn ($query) => $query->where('learner_id', $learner->id)
        )->pluck('activity_id');

        $unlockedActivities = Activity::whereIn('id', $unlockedListingActivityIds)
            ->where('status', 'Approved')
            ->whereNotIn('id', $assignedActivities->pluck('id'))
            ->get();

        $options = $assignedActivities->map(fn ($activity) => ['activity' => $activity, 'source' => 'Assigned by your Teacher'])
            ->concat($unlockedActivities->map(fn ($activity) => ['activity' => $activity, 'source' => 'Extra Practice']))
            ->values();

        // An activity far too long for where this child is now (see ActivityFit) is never the one "picked just for
        // you" and never put first: the ones they can read come first, and the long one waits at the end, marked
        // "for later". It is not hidden, so nothing a teacher gave is lost; it is simply not what a child who is still
        // learning to sound out words meets first.
        [$ready, $later] = $options->partition(fn (array $o) => ActivityFit::forLearner($o['activity'], $learner)['verdict'] !== ActivityFit::BLOCKED);

        return $this->applyPatternPractice($learner, $this->applyAdaptiveRecommendation($learner, $ready->values()))
            ->concat($later->map(fn (array $o) => $o + ['later' => true])->values())
            ->values();
    }

    /**
     * How a repeating kind of mistake is said to a CHILD: what to practise, never what went wrong.
     * (The adult wording lives in ErrorPatterns::CATEGORIES.)
     */
    private const PRACTICE_WORDING = [
        'small_words' => 'Practice small words',
        'endings' => 'Practice word endings',
        'vowels' => 'Practice middle sounds',
        'beginning' => 'Practice first sounds',
        'ending_sound' => 'Practice last sounds',
        'blends' => 'Practice letter blends',
        'syllables' => 'Practice long words',
        'look_alike' => 'Practice looking closely at letters',
        'skipped' => 'Practice reading every word',
        'other' => 'Practice sounding words out',
    ];

    /**
     * Uses what the child's own readings show (ErrorPatterns). When there is a clear repeating kind of
     * mistake, the available story that practises it best is moved up (just behind the recommender's
     * own pick) and tagged with what it practises. It only ever reorders what the child may already
     * open, so a teacher's assignment is never hidden, and it says nothing when there is no clear
     * pattern or no story fits well (the same 0.15 bar the Teacher's suggestions use).
     */
    private function applyPatternPractice(Learner $learner, Collection $options): Collection
    {
        if ($options->count() < 2) {
            return $options;
        }

        $profile = ErrorPatterns::forLearner($learner);
        $pattern = ErrorPatterns::mainPattern($profile);

        if ($pattern === null) {
            return $options;
        }

        $best = null;
        $bestFit = 0.15;

        foreach ($options as $i => $option) {
            // The recommender's own pick keeps its own label and place.
            if (str_contains($option['source'], 'Picked just for you')) {
                continue;
            }

            $fit = ErrorPatterns::fit($option['activity'], $pattern, $profile['missedWords']);

            if ($fit > $bestFit) {
                $best = $i;
                $bestFit = $fit;
            }
        }

        if ($best === null) {
            return $options;
        }

        $chosen = $options->get($best);
        $chosen['practice'] = self::PRACTICE_WORDING[$pattern] ?? self::PRACTICE_WORDING['other'];

        $rest = $options->reject(fn ($option, int $i) => $i === $best)->values();
        $position = $rest->isNotEmpty() && str_contains($rest->first()['source'], 'Picked just for you') ? 1 : 0;

        return $rest->slice(0, $position)->concat([$chosen])->concat($rest->slice($position))->values();
    }

    /**
     * Adaptive_Recommendator step (Learner Actor Prompt Step 3's "Adaptive
     * Recommend" stage) — labels and prioritizes one already-available
     * option to the front of the list, rather than ever generating new
     * content on the Learner's behalf. If nothing available matches the
     * recommendation, the options are returned completely unchanged —
     * never a misleading label on a near-match.
     */
    private function applyAdaptiveRecommendation(Learner $learner, Collection $options): Collection
    {
        $focus = $learner->focusSubdomain();

        if (! $focus) {
            return $options;
        }

        $focusDifficulty = $learner->focusDifficulty();
        $alignment = app(MatatagAlignmentResolver::class);

        $matchIndex = $options->search(function (array $option) use ($alignment, $focus, $focusDifficulty) {
            $activity = $option['activity'];

            if ($alignment->subdomainFor($activity) !== $focus) {
                return false;
            }

            return $focusDifficulty === null
                || strtolower($activity->difficulty_tier) === $focusDifficulty;
        });

        if ($matchIndex === false) {
            return $options;
        }

        $recommended = $options->get($matchIndex);
        $recommended['source'] = 'Picked just for you';

        return collect([$recommended])
            ->concat($options->reject(fn ($option, int $i) => $i === $matchIndex)->values());
    }
}
