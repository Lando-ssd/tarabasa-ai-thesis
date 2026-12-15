<?php

namespace App\Models;

use App\Support\ErrorPatterns;
use App\Support\ReadingLevel;
use Illuminate\Auth\Authenticatable;
use Illuminate\Contracts\Auth\Authenticatable as AuthenticatableContract;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\HasApiTokens;

/**
 * A Learner never has a password or email (Learner Actor Prompt, Rule 1)
 * but still needs its own login session, separate from the 'web' guard
 * Users authenticate on — see config/auth.php's 'learner' guard. Kept as
 * a plain Model implementing Authenticatable directly (not extending
 * Laravel's Foundation\Auth\User base) so it doesn't pick up unrelated
 * concerns like password-reset or email verification.
 *
 * HasApiTokens (Sanctum) is the mobile app's auth mechanism — a real
 * bearer token issued at login, completely independent of the 'learner'
 * session guard the web app uses. Works on any Eloquent model, not just
 * a "User" — Sanctum just needs createToken()/tokens() from the trait.
 */
class Learner extends Model implements AuthenticatableContract
{
    use Authenticatable, HasApiTokens;

    public $timestamps = false;

    protected $fillable = [
        'learner_code',
        'class_id',
        'first_name',
        'middle_name',
        'last_name',
        'grade_level',
        'pin',
        'avatar_id',
        'avatar_photo_path',
        'photo_version',
        'mastery_level',
        'competency_states',
        'next_recommended_competency',
        'next_recommended_difficulty',
        'subdomain_states',
        'next_recommended_subdomain',
        'theme_color',
        'learning_style',
        'reading_stage',
        'placement_answers',
        'points',
        'streak',
        'status',
        'reading_font_step',
        'supports',
        'interests',
        'reading_rung',
        'rung_changed_at',
        'reading_band',
        'reading_band_rung',
    ];

    protected $hidden = [
        'pin',
    ];

    /** A child their family archived: hidden, cannot sign in, kept, and restorable (ArchiveService). */
    public function isArchived(): bool
    {
        return $this->archived_at !== null;
    }

    protected function casts(): array
    {
        return [
            // A Learner's PIN is a real credential (Learner Actor Prompt,
            // Step 1) even though it's only 4 digits — hashed exactly like
            // a User's password, never stored or compared in plain text.
            'pin' => 'hashed',
            // Adaptive_Recommendator's own CurrentState shape, stored
            // verbatim — see the migration comment for why this repo owns
            // this state at all.
            'competency_states' => 'array',
            'subdomain_states' => 'array',
            // The Parent's own answers at sign up; see DiagnosticPlacement.
            'placement_answers' => 'array',
            // When the child last moved on the reading ladder (ReadingProgression counts only readings after it).
            'rung_changed_at' => 'datetime',
            // What helps this child (the Parent ticks), and what they like reading about.
            'supports' => 'array',
            'interests' => 'array',
            'archived_at' => 'datetime',
        ];
    }

    /**
     * The Authenticatable contract expects a "password" concept — a
     * Learner's real credential is its hashed PIN instead.
     */
    public function getAuthPassword(): string
    {
        return $this->pin;
    }

    public function schoolClass(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(SchoolClass::class, 'class_id');
    }

    public function parents(): \Illuminate\Database\Eloquent\Relations\BelongsToMany
    {
        return $this->belongsToMany(ParentAccount::class, 'parent_learners', 'learner_id', 'parent_id')
            ->withPivot(['relationship', 'is_creator', 'linked_at']);
    }

    public function photo(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(LearnerPhoto::class);
    }

    /**
     * Where this child's photo is shown from, or null when there is none. Every page and the phone API ask here, so there is one
     * answer. The address is not public: the picture is only handed to someone allowed to see this child (LearnerPhotoController).
     * `photo_version` is a column of the child's own row, so a list of children needs no extra query to know who has a photo.
     */
    public function photoUrl(): ?string
    {
        return $this->photo_version ? route('photos.learner', ['learner' => $this->id, 'v' => $this->photo_version]) : null;
    }

    public function promotionRecords(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(PromotionRecord::class);
    }

    /** Every finished first reading check (normally one), newest last. */
    public function readingChecks(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(ReadingCheck::class);
    }

    public function readingSessions(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(ReadingSession::class);
    }

    /**
     * LearnerHistory_Addition.txt Part 1 — computed from PromotionRecord
     * alone, no new table. A Pending record where THIS Learner is the
     * subject (released but not yet claimed) never needs handling here:
     * that means class_id is null, so this Learner isn't showing inside
     * any Teacher's Class Management roster to begin with.
     */
    public function promotionHistorySummary(): array
    {
        // Reads from the already-loaded relation (in-memory filter/sort)
        // rather than firing a fresh query, so eager-loading
        // `learners.promotionRecords.releasedFromClass` in Class
        // Management's index actually avoids N+1 across a whole roster.
        $claimed = $this->promotionRecords
            ->where('status', 'Claimed')
            ->sortBy('claimed_at')
            ->values();

        if ($claimed->isEmpty()) {
            return ['headline' => 'New to the system. No prior grade history.', 'chain' => []];
        }

        $latest = $claimed->last();
        $headline = "Promoted from a previous class, now in {$latest->next_grade} since {$latest->claimed_at->format('M Y')}.";

        $chain = $claimed->count() > 1
            ? $claimed->map(fn (PromotionRecord $r) => "{$r->releasedFromGrade()} to {$r->next_grade} (claimed {$r->claimed_at->format('M Y')})")->all()
            : [];

        return ['headline' => $headline, 'chain' => $chain];
    }

    /**
     * LearnerHistory_Addition.txt Part 2 — the Learner's ENTIRE lifetime
     * session history, not scoped to the current Teacher or school year,
     * so a new Teacher after a promotion sees where this child actually
     * stands instead of starting blind. Always a real level name (the Teacher's
     * Phil-IRI words, see config/reading_levels.php), never a subjective "Good"/"Weak" word.
     */
    public function proficiencyTrajectorySummary(): string
    {
        $sessions = $this->readingSessions->sortBy('timestamp')->values();

        if ($sessions->isEmpty()) {
            return 'No reading sessions recorded yet. Starting level: '.($this->mastery_level ?? 'New');
        }

        // The Teacher's own words (Non-reader, Emerging, Instructional, Independent), the same ones the level chip shows: where the child
        // stood before the first reading, and the level they have now (ReadingLevel::band, which follows the child's own grade). Readings
        // made before the steps were saved have no step, so those fall back to the stored three-tier word.
        $first = $sessions->first();
        $last = $sessions->last();
        $startedAt = $first->rung_before !== null
            ? ReadingLevel::bandShort($this->bandAtStep((int) $first->rung_before))
            : ($first->level_before ?? 'New');
        $now = ReadingLevel::band($this);
        $currentlyAt = $last->rung_after !== null && $now !== 'unchecked'
            ? ReadingLevel::bandShort($now)
            : ($last->level_after ?? ($this->mastery_level ?? 'New'));

        return "Started at {$startedAt}, now {$currentlyAt}.";
    }

    /**
     * The level this child had on a ladder step: the level the first reading check gave when the step is the one it placed them on,
     * otherwise the level that step is for a child of their own grade (ReadingLevel::bandForGrade), the same rule the chip follows.
     */
    private function bandAtStep(int $rung): string
    {
        if ($this->reading_band !== null && isset(ReadingLevel::BAND_ORDER[$this->reading_band]) && (int) $this->reading_band_rung === $rung) {
            return $this->reading_band;
        }

        return ReadingLevel::bandForGrade($rung, (string) $this->grade_level);
    }

    /**
     * The subdomains the app can actually give a learner practice in today,
     * from config/matatag_subdomains.php (see the PROVISIONAL note there).
     * The recommender knows five; showing a child a "Sounds and Rhymes" step
     * they could never start would be a fake promise, so only these (plus
     * anything they already have a real proficiency in) are shown.
     *
     * @return list<string>
     */
    public function practiceableSubdomains(): array
    {
        return array_values(array_unique(array_values(config('matatag_subdomains.activity_subdomain', []))));
    }

    /**
     * The subdomain this learner should practice next, for display and for
     * the activity picker. It is the recommender's own recommendation when
     * the app has activities for it. When the recommender points at a
     * subdomain the app has no content for yet (it always starts with the
     * ones nobody has assessed), fall back to the practiceable subdomain the
     * learner is weakest in among those they have actually been measured on,
     * and to the diagnostic's own subdomain before anything is measured.
     * Returns null before the recommender has produced any state at all.
     */
    public function focusSubdomain(): ?string
    {
        if ($this->subdomain_states === null) {
            return null;
        }

        $practiceable = $this->practiceableSubdomains();
        $recommended = $this->next_recommended_subdomain;

        if ($recommended && in_array($recommended, $practiceable, true)) {
            return $recommended;
        }

        $measured = collect($practiceable)
            ->filter(fn (string $name) => isset($this->subdomain_states[$name]['proficiency']))
            ->sortBy(fn (string $name) => $this->subdomain_states[$name]['proficiency']);

        return $measured->first() ?? config('matatag_subdomains.diagnostic_subdomain');
    }

    /**
     * The difficulty to pair with focusSubdomain(): the recommender's own
     * when the focus is its recommendation, otherwise that subdomain's own
     * current difficulty from the learner's state (easy when never measured).
     */
    public function focusDifficulty(): ?string
    {
        $focus = $this->focusSubdomain();

        if ($focus === null) {
            return null;
        }

        if ($focus === $this->next_recommended_subdomain) {
            return $this->next_recommended_difficulty;
        }

        return $this->subdomain_states[$focus]['difficulty'] ?? 'easy';
    }

    /**
     * Makes the Adaptive_Recommendator engine's per-subdomain state
     * (proficiency/difficulty/confidence, real 0-100 and easy/medium/hard
     * values) presentable to a young reader (the Learner dashboard) and to a
     * Teacher or Parent (Analytics, Progress) without each place needing its
     * own copy of the subdomain-to-friendly-name mapping. Returns [] when
     * the learner has no subdomain_states yet, so callers render an honest
     * "not started" state rather than a fabricated one.
     */
    public function subdomainProgressSummary(): array
    {
        if ($this->subdomain_states === null) {
            return [];
        }

        $grade = (int) substr((string) $this->grade_level, 6);
        $practiceable = $this->practiceableSubdomains();
        $focus = $this->focusSubdomain();
        $labels = config('matatag_subdomains.labels');
        $difficultyWords = config('matatag_subdomains.difficulty_words');

        return collect(config("matatag_subdomains.grade_subdomains.{$grade}", []))
            ->filter(fn (string $name) => in_array($name, $practiceable, true) || isset($this->subdomain_states[$name]['proficiency']))
            ->map(function (string $name) use ($labels, $difficultyWords, $focus) {
                $state = $this->subdomain_states[$name] ?? [];
                $difficulty = $state['difficulty'] ?? null;

                return [
                    'key' => $name,
                    'label' => $labels[$name]['label'] ?? $name,
                    'description' => $labels[$name]['description'] ?? '',
                    'startHint' => $labels[$name]['start_hint'] ?? null,
                    'proficiency' => $state['proficiency'] ?? null,
                    'difficulty' => $difficulty,
                    'difficultyWord' => $difficulty ? ($difficultyWords[$difficulty] ?? null) : null,
                    'isUpNext' => $name === $focus,
                ];
            })
            ->values()
            ->all();
    }

    /**
     * The distinct calendar days (Y-m-d) this learner finished a real Practice
     * reading on, newest first. The one source for the day streak and for any
     * badge or chart that cares about WHICH days someone read.
     *
     * @return \Illuminate\Support\Collection<int, string>
     */
    public function practiceReadingDays(): \Illuminate\Support\Collection
    {
        // A roster that already loaded each learner's sessions (Class Management) reuses them
        // instead of asking the database once per learner.
        $sessions = $this->relationLoaded('readingSessions')
            ? $this->readingSessions->where('session_type', 'Practice')
            : ReadingSession::where('learner_id', $this->id)->where('session_type', 'Practice')->get();

        return $sessions
            ->pluck('timestamp')
            ->map(fn ($timestamp) => \App\Support\LearnerClock::local($timestamp)->toDateString())
            ->unique()
            ->sortDesc()
            ->values();
    }

    /**
     * Consecutive days with at least one real Practice reading, counting back
     * from today. A day with no reading only breaks the streak once it is over,
     * so someone who read yesterday still has it until the end of today.
     *
     * This is derived from the readings themselves and never written back: the
     * stored `streak` column (one point per scored reading, with no calendar
     * reset) is untouched, because "8 days in a row" must mean 8 real days.
     */
    public function readingDayStreak(): int
    {
        $days = $this->practiceReadingDays();

        if ($days->isEmpty()) {
            return 0;
        }

        $today = \App\Support\LearnerClock::now()->toDateString();
        $yesterday = \App\Support\LearnerClock::now()->subDay()->toDateString();

        if (! in_array($days->first(), [$today, $yesterday], true)) {
            return 0;
        }

        $streak = 0;
        $expected = \Illuminate\Support\Carbon::parse($days->first());

        foreach ($days as $day) {
            if ($day !== $expected->toDateString()) {
                break;
            }

            $streak++;
            $expected = $expected->subDay();
        }

        return $streak;
    }

    /**
     * The one shared source for "how much real reading happened this
     * week" — used by both Weekly Goal (a single count vs. a target) and
     * the Growth panel (the same sessions bucketed by weekday), so the
     * two panels can never quietly disagree about which sessions count
     * or where the week boundary falls. Practice only, same convention
     * as Analytics/Badges/Bookshelf — a Diagnostic passage is system-
     * generated throwaway content, never a "story read" a child chose.
     * Carbon's default week start (Monday, since APP_LOCALE has no
     * week_starts_at override) is used as-is rather than hardcoded.
     */
    public function thisWeeksPracticeReadingSessions(): \Illuminate\Support\Collection
    {
        return ReadingSession::where('learner_id', $this->id)
            ->where('session_type', 'Practice')
            ->whereBetween('timestamp', [
                \App\Support\LearnerClock::toStorage(\App\Support\LearnerClock::now()->startOfWeek()),
                \App\Support\LearnerClock::toStorage(\App\Support\LearnerClock::now()->endOfWeek()),
            ])
            ->get();
    }

    /**
     * "My Bookshelf" — Activities this Learner has genuinely completed a
     * real Practice reading of before, one row per distinct Activity
     * (real times-read count, most recent date, best accuracy). Moved
     * here from BookshelfController::index() when the Bookshelf list
     * moved from its own page onto the single-dashboard collage — the
     * real re-read task screens (BookshelfController::reread()/
     * submitReread()) still use Activity::hasCompletedPracticeReadingFor()
     * as their own, separately-scoped access check.
     */
    public function bookshelfBooks(): \Illuminate\Support\Collection
    {
        return ReadingSession::where('learner_id', $this->id)
            ->where('session_type', 'Practice')
            ->with('activity')
            ->get()
            ->filter(fn (ReadingSession $session) => $session->activity !== null)
            ->groupBy('activity_id')
            ->map(fn ($sessions) => [
                'activity' => $sessions->first()->activity,
                'timesRead' => $sessions->count(),
                'mostRecentDate' => $sessions->max('timestamp'),
                'bestAccuracy' => $sessions->max('accuracy_percent'),
            ])
            ->sortByDesc('mostRecentDate')
            ->values();
    }

    /**
     * Practice Games: which of the read-aloud games leads the Games hub for this child. Every game is a reading game, so
     * the choice comes from where the child is on the reading path and from the words they have been missing:
     *  - still on the letters step: Sound Hunt (listening for rhymes and sounds, no microphone) where the caller has it, otherwise Word
     *    Train (a row of letters)
     *  - reads longer words in pieces (their main kind of mistake, from ErrorPatterns): Syllable Steps, which cuts a longer word
     *    into its parts and joins them back (the syllable method, config/syllable_method.php)
     *  - has words they keep missing: Balloon Pop (it drills those very words)
     *  - on the first-words step: Word Train (a row of words)
     *  - otherwise: Sentence Stars (reading whole sentences)
     * Never a gate: every game stays playable. Returns null only when the app does not know the child's step yet, so the caller
     * can show a neutral state rather than a made up one. `reason` says why, for the hub's one line tip.
     *
     * `$withSyllableSteps` is false for the phone app's API until the phone has that game: a build that does not know it must never
     * be told to lead with it. `$withSoundHunt` is the same for Sound Hunt, and is false by default so that a caller that has not asked
     * for it (an older phone build) keeps the answer it always had; the website asks for it.
     *
     * @return null|array{game: string, reason: string}
     */
    public function recommendedGameFocus(bool $withSyllableSteps = true, bool $withSoundHunt = false): ?array
    {
        $rung = ReadingLevel::rung($this);

        if ($rung === null) {
            return null;
        }

        if ($rung === 0) {
            return $withSoundHunt
                ? ['game' => 'sound-hunt', 'reason' => 'sounds']
                : ['game' => 'word-train', 'reason' => 'letters'];
        }

        if ($withSyllableSteps && ErrorPatterns::mainPattern(ErrorPatterns::forLearner($this)) === 'syllables') {
            return ['game' => 'syllable-steps', 'reason' => 'long-words'];
        }

        $hasStrugglingWords = PersonalWordBank::where('learner_id', $this->id)
            ->toPractise()
            ->where('mastery_status', 'Struggling')
            ->exists();

        if ($hasStrugglingWords) {
            return ['game' => 'balloon-pop', 'reason' => 'own-words'];
        }

        return $rung === 1
            ? ['game' => 'word-train', 'reason' => 'first-words']
            : ['game' => 'sentence-stars', 'reason' => 'sentences'];
    }

    /**
     * The passage-text size step (1=Small ... 5=Extra Large) actually
     * used for this Learner — their own explicit choice if they've ever
     * made one, otherwise a sensible grade-based starting point (younger
     * grades default larger). The +/- control on the reading screens
     * only ever writes an explicit value into reading_font_step; this
     * method is the one place that resolves "what size right now,"
     * shared by both reading screens instead of duplicating the
     * grade-to-default mapping in two places.
     */
    public function effectiveReadingFontStep(): int
    {
        if ($this->reading_font_step !== null) {
            return $this->reading_font_step;
        }

        return match ((int) substr($this->grade_level, 6)) {
            1 => 4,
            3 => 2,
            default => 3,
        };
    }

    /**
     * "TB26-48213" style (see LearnerCode), generated once at creation, retried on the rare
     * collision (learner_code is UNIQUE in the schema).
     */
    public static function generateUniqueCode(): string
    {
        return \App\Support\LearnerCode::generate();
    }
}
