<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Activity extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'created_by_teacher_id',
        'generation_id',
        'bundle_title',
        'grade_level',
        'competency',
        'competency_label',
        'activity_type',
        'purpose',
        'curriculum_code',
        'check_rung',
        'difficulty_tier',
        'ai_difficulty_tier',
        'variant_label',
        'topic',
        'teacher_notes',
        'generation_basis',
        'title',
        'instructions',
        'passage_text',
        'reference_text',
        'word_count',
        'target_skills',
        'reading_features',
        'follow_up_questions',
        'status',
        'shared_to_repository',
        'picture',
        'word_pictures',
        'photo_version',
    ];

    protected function casts(): array
    {
        return [
            'target_skills' => 'array',
            'reading_features' => 'array',
            'follow_up_questions' => 'array',
            'generation_basis' => 'array',
            'shared_to_repository' => 'boolean',
            'word_pictures' => 'boolean',
        ];
    }

    public function teacher(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Teacher::class, 'created_by_teacher_id');
    }

    public function assignments(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(ActivityAssignment::class);
    }

    public function repositoryListing(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(OpenRepositoryListing::class);
    }

    public function readingSessions(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(ReadingSession::class);
    }

    /** Counts words the way the generator does, so an edited text still gets a comparable count. */
    public static function countWords(string $text): int
    {
        return preg_match_all("/[A-Za-z]+(?:['’-][A-Za-z]+)?/u", $text);
    }

    public function typeLabel(): string
    {
        return config('activity_competencies.activity_type_labels.'.$this->activity_type, $this->activity_type);
    }

    public function gradeNumber(): int
    {
        return (int) substr($this->grade_level, 6);
    }

    /** [min, max] words the generator writes for this activity's grade, type and level, or null. */
    public function levelBand(?string $tier = null): ?array
    {
        $tier = strtolower($tier ?? $this->difficulty_tier);

        return config("activity_levels.bands.{$this->activity_type}.{$this->gradeNumber()}.{$tier}");
    }

    /**
     * One line saying why a draft sits in the level the AI chose: its length against the usual
     * range for the grade, activity type and level. Nothing here approves anything; the Teacher
     * decides the level.
     */
    public function whyLevel(): string
    {
        $tier = $this->ai_difficulty_tier ?? $this->difficulty_tier;
        $band = $this->levelBand($tier);

        if ($band && $this->word_count) {
            $range = "the usual {$this->grade_level} {$tier} range ({$band[0]} to {$band[1]})";

            return match (true) {
                $this->word_count > $band[1] => "{$this->word_count} words is above {$range}.",
                $this->word_count < $band[0] => "{$this->word_count} words is below {$range}.",
                default => "{$this->word_count} words is inside {$range}.",
            };
        }

        return $this->reading_features[0] ?? 'The AI chose this level from how familiar the words are and how long the text is.';
    }

    /** Whether the text's length sits inside the usual range for the level it is in (null: unknown). */
    public function lengthFitsLevel(): ?bool
    {
        $band = $this->levelBand();

        return ($band && $this->word_count) ? ($this->word_count >= $band[0] && $this->word_count <= $band[1]) : null;
    }

    /** The Teacher put it in a different level than the AI suggested. */
    public function movedByTeacher(): bool
    {
        return $this->ai_difficulty_tier !== null && $this->ai_difficulty_tier !== $this->difficulty_tier;
    }

    /**
     * A short note for the generator about how this Teacher has re-leveled earlier activities of
     * the same grade and activity type, so it can calibrate. The generator has no feedback
     * endpoint; its `teacher_notes` field is the one channel it reads. Null when nothing moved.
     */
    public static function calibrationNote(int $teacherId, string $gradeLevel, string $activityType): ?string
    {
        $moved = self::where('created_by_teacher_id', $teacherId)
            ->where('grade_level', $gradeLevel)
            ->where('activity_type', $activityType)
            ->where('status', 'Approved')
            ->whereNotNull('ai_difficulty_tier')
            ->whereColumn('ai_difficulty_tier', '!=', 'difficulty_tier')
            ->latest('id')
            ->limit(30)
            ->get(['ai_difficulty_tier', 'difficulty_tier']);

        if ($moved->isEmpty()) {
            return null;
        }

        $parts = $moved->groupBy(fn (self $a) => $a->ai_difficulty_tier.'>'.$a->difficulty_tier)
            ->map(fn ($group, $key) => [explode('>', $key), $group->count()])
            ->map(fn (array $row) => "{$row[1]} text".($row[1] === 1 ? '' : 's')." the AI called {$row[0][0]} placed in {$row[0][1]} by the teacher")
            ->values()
            ->implode('; ');

        return "Teacher calibration from earlier texts for this grade and activity type: {$parts}. Match the teacher's sense of difficulty.";
    }

    /**
     * The first-login check's letters rung: a row of six letters the child
     * names aloud. Not something the generator makes, so it has its own
     * activity type ('phonics', one of Reading-api's speech types) that the
     * app uses for nothing else; see config/diagnostic.php.
     */
    public function isLetterCheck(): bool
    {
        return $this->purpose === 'diagnostic' && $this->activity_type === 'phonics';
    }

    /**
     * Shared by ActivityController (Teacher-authored) and
     * LearnerDiagnosticController (system-generated diagnostic passages)
     * — both create real Activity rows from the exact same
     * gemini_activity_gen bundle response shape, just with different
     * fixed attributes (teacher/topic vs. none/purpose=diagnostic).
     * $baseAttributes must already include a resolved competency_label.
     */
    public static function createManyFromBundle(array $bundleData, array $baseAttributes, ?array $wanted = null): \Illuminate\Support\Collection
    {
        $generationId = $bundleData['generation_id'] ?? (string) \Illuminate\Support\Str::uuid();
        $created = collect();

        foreach (['easy' => 'Easy', 'medium' => 'Medium', 'hard' => 'Hard'] as $apiKey => $tierLabel) {
            $variants = $bundleData['levels'][$apiKey] ?? [];

            // The generator always writes all three levels. A Teacher who only asked for some
            // of them (or fewer of a level) keeps just those; $wanted is ['Easy' => n, ...].
            if ($wanted !== null) {
                $variants = array_slice($variants, 0, (int) ($wanted[$tierLabel] ?? 0));
            }

            foreach ($variants as $variant) {
                $pictures = \App\Support\ActivityPictures::defaultsFor(
                    (string) ($baseAttributes['activity_type'] ?? ''),
                    (string) ($baseAttributes['competency'] ?? ''),
                    (string) ($variant['title'] ?? $bundleData['bundle_title'] ?? ''),
                    (string) ($variant['display_text'] ?? ''),
                );

                $created->push(self::create(array_merge($baseAttributes, $pictures, [
                    'generation_id' => $generationId,
                    'bundle_title' => $bundleData['bundle_title'] ?? null,
                    'difficulty_tier' => $tierLabel,
                    'ai_difficulty_tier' => $tierLabel,
                    'variant_label' => $variant['variant_label'] ?? null,
                    'title' => $variant['title'] ?? $bundleData['bundle_title'] ?? 'Untitled Activity',
                    'instructions' => $variant['instructions'] ?? '',
                    'passage_text' => $variant['display_text'] ?? '',
                    'reference_text' => $variant['reference_text'] ?? null,
                    'word_count' => $variant['word_count'] ?? null,
                    'target_skills' => $variant['target_skills'] ?? [],
                    'reading_features' => $variant['reading_features'] ?? [],
                    'follow_up_questions' => $variant['follow_up_questions'] ?? [],
                    'status' => 'Draft',
                ])));
            }
        }

        return $created;
    }

    /**
     * The real Learner-side access boundary — shared by every Learner-
     * facing controller that touches an Activity, so this security-
     * critical check only ever lives in one place. (A near-identical
     * copy of this once had a real bug: an unclassed Learner could open
     * any learner-direct assignment because Laravel silently turns
     * where('class_id', null) into "class_id IS NULL" — fixed here by
     * only adding that clause when the Learner actually has a class_id.)
     */
    public function isAccessibleByLearner(Learner $learner): bool
    {
        if ($this->status !== 'Approved') {
            return false;
        }

        return $this->isAssignedToLearner($learner) || $this->isUnlockedForLearner($learner);
    }

    public function isAssignedToLearner(Learner $learner): bool
    {
        return ActivityAssignment::reachingLearner($learner)
            ->where('activity_id', $this->id)
            ->exists();
    }

    /**
     * Open Repository — a Parent unlocked this specific Activity for
     * this specific Learner (never a flat platform subscription).
     */
    public function isUnlockedForLearner(Learner $learner): bool
    {
        return $this->repositoryListing !== null
            && $this->repositoryListing->isUnlockedFor($learner->id);
    }

    /**
     * Learner Actor Prompt Step 6: initiatedBy is determined by HOW this
     * activity was reached, never guessed — 'Teacher' if it came from an
     * assignment, 'Parent' if it came from an unlocked repository item.
     * Assignment wins if somehow both are true (a Teacher assigning
     * their own shared content to the same Learner who also unlocked
     * it) since that's the more specific, more recent intent.
     */
    public function initiatedBySourceFor(Learner $learner): string
    {
        return $this->isAssignedToLearner($learner) ? 'Teacher' : 'Parent';
    }

    /**
     * "My Bookshelf" access boundary — deliberately NOT
     * isAccessibleByLearner(). That check is about whether a Teacher
     * assignment or Parent unlock is currently live; Bookshelf is a
     * Learner's own reading history, which should stay revisitable even
     * if the original assignment/unlock has since gone away (a Teacher
     * un-assigning something doesn't erase that the child already read
     * it). The real, correct question here is simply: did this Learner
     * genuinely complete a real Practice reading of this Activity before?
     */
    public function hasCompletedPracticeReadingFor(Learner $learner): bool
    {
        return $this->readingSessions()
            ->where('learner_id', $learner->id)
            ->where('session_type', 'Practice')
            ->exists();
    }
}
