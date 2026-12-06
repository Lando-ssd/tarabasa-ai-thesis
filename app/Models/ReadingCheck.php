<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One finished first reading check, with every number behind the level it gave (LearnerDiagnosticService::finish). The teacher
 * reads it as a record like Phil-IRI's Forms 3 and 4; the parent sees the same numbers in plainer words; the child sees only
 * their step. `parts` holds the letters and words parts, `stories` one entry per story read (see LearnerDiagnosticService).
 */
class ReadingCheck extends Model
{
    protected $fillable = [
        'learner_id',
        'grade_level',
        'letters_correct',
        'letters_total',
        'words_correct',
        'words_total',
        'parts',
        'stories',
        'band',
        'start_rung',
        'channel',
        'started_at',
        'finished_at',
    ];

    protected $casts = [
        'parts' => 'array',
        'stories' => 'array',
        'start_rung' => 'integer',
        'started_at' => 'datetime',
        'finished_at' => 'datetime',
    ];

    public function learner(): BelongsTo
    {
        return $this->belongsTo(Learner::class);
    }

    /** The latest finished check of a child, or null. */
    public static function latestFor(Learner $learner): ?self
    {
        return self::where('learner_id', $learner->id)->whereNotNull('finished_at')->latest('finished_at')->latest('id')->first();
    }
}
