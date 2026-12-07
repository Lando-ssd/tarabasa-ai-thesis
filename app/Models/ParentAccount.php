<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ParentAccount extends Model
{
    /**
     * Maps to the real 'parents' table from schema.sql.
     * Named ParentAccount (not Parent) because 'Parent' is a
     * reserved word in PHP.
     */
    protected $table = 'parents';

    public $timestamps = false;

    protected $fillable = [
        'user_id',
        // The language and text size of this parent's own screens (ParentScreenSettings).
        'ui_language',
        'ui_text_size',
    ];

    public function user(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** The children shown to this parent: the ones not archived. Archived children are in archivedLearners(); allLearners() has both. */
    public function learners(): \Illuminate\Database\Eloquent\Relations\BelongsToMany
    {
        return $this->allLearners()->whereNull('learners.archived_at');
    }

    public function archivedLearners(): \Illuminate\Database\Eloquent\Relations\BelongsToMany
    {
        return $this->allLearners()->whereNotNull('learners.archived_at')->orderByDesc('learners.archived_at');
    }

    /** Every child linked to this parent, archived or not. For restoring and for erasing an account, where none may be missed. */
    public function allLearners(): \Illuminate\Database\Eloquent\Relations\BelongsToMany
    {
        return $this->belongsToMany(Learner::class, 'parent_learners', 'parent_id', 'learner_id')
            ->withPivot(['relationship', 'is_creator', 'linked_at']);
    }
}
