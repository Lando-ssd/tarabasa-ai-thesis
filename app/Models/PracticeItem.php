<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One practice word or sentence. teacher_id is null for the starter set (the Admin edits it for everyone) and a Teacher's id for an item of
 * their own, used only for the learners in that Teacher's class. A Teacher never deletes a starter item: they hide it for their class.
 */
class PracticeItem extends Model
{
    public const WORD = 'word';

    public const SENTENCE = 'sentence';

    protected $fillable = ['kind', 'text', 'level', 'topic_key', 'teacher_id'];

    public function scopeStarter(Builder $query): void
    {
        $query->whereNull('teacher_id');
    }

    public function scopeOwnedBy(Builder $query, int $teacherId): void
    {
        $query->where('teacher_id', $teacherId);
    }

    public function scopeOfKind(Builder $query, string $kind): void
    {
        $query->where('kind', $kind);
    }

    public function isStarter(): bool
    {
        return $this->teacher_id === null;
    }

    public function teacher(): BelongsTo
    {
        return $this->belongsTo(Teacher::class);
    }

    public function hides(): HasMany
    {
        return $this->hasMany(PracticeItemHide::class);
    }
}
