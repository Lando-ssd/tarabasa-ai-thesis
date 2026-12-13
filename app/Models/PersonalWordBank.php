<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PersonalWordBank extends Model
{
    public $timestamps = false;

    protected $table = 'personal_word_bank';

    protected $fillable = [
        'learner_id',
        'session_id',
        'word',
        'skill_type',
        'mastery_status',
        'times_drilled',
        'last_reviewed',
        'practised_on',
        'removed_at',
    ];

    protected function casts(): array
    {
        return ['last_reviewed' => 'datetime', 'removed_at' => 'datetime'];
    }

    /** Words still to practise: not learned yet, and not taken off the list by a teacher or parent. */
    public function scopeToPractise(\Illuminate\Database\Eloquent\Builder $query): void
    {
        $query->whereNull('removed_at')->whereIn('mastery_status', ['Struggling', 'Improving']);
    }

    /** Words the child has learned (and nobody removed). */
    public function scopeLearned(\Illuminate\Database\Eloquent\Builder $query): void
    {
        $query->whereNull('removed_at')->where('mastery_status', 'Mastered');
    }

    /** What a teacher or parent is shown: the words still to practise, and the ones that were removed. */
    public function scopeForAdults($query)
    {
        return $query->where(fn ($q) => $q->where(fn ($q) => $q->toPractise())->orWhereNotNull('removed_at'));
    }

    public function learner(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Learner::class);
    }

    public function session(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(ReadingSession::class, 'session_id');
    }
}
