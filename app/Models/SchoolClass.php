<?php

namespace App\Models;

use App\Support\SchoolYears;
use Illuminate\Database\Eloquent\Model;

class SchoolClass extends Model
{
    /**
     * Maps to the real 'classes' table from schema.sql.
     * Named SchoolClass (not Class) because 'class' is a reserved word
     * in PHP — same reasoning as ParentAccount for the 'parents' table.
     */
    protected $table = 'classes';

    public $timestamps = false;

    protected $fillable = [
        'teacher_id',
        'name',
        'grade_level',
        'section',
        'group_tag',
        'school_year',
    ];

    protected $casts = ['archived_at' => 'datetime'];

    /**
     * Can a learner of this grade be in this class? A class holds ONE grade, its own, with no exception: a Grade 1 class
     * is only for Grade 1 learners, Grade 2 for Grade 2, Grade 3 for Grade 3, even when its teacher handles several
     * grades (such a teacher opens one class per grade). A learner with no grade on record is never turned away for it:
     * there is nothing to compare.
     */
    public function acceptsGrade(?string $grade): bool
    {
        return $grade === null || $grade === '' || $grade === $this->grade_level;
    }

    public function teacher(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Teacher::class);
    }

    public function learners(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(Learner::class, 'class_id');
    }

    protected static function booted(): void
    {
        // An archived class is hidden everywhere without each query having to remember it (see ArchiveService and
        // TeacherClassService::archive). Only the Archived list, a restore and an erasure ask for it with withArchived().
        static::addGlobalScope('notArchived', fn ($query) => $query->whereNull('classes.archived_at'));

        // A class makes (or ends) a school year label, so what a teacher's years are changes with it.
        static::saved(fn () => app(SchoolYears::class)->forget());
        static::deleted(fn () => app(SchoolYears::class)->forget());
    }

    /**
     * The label of the school year a class made today would belong to by the OLD fixed rule (1 June). The app does not use it any
     * more: a teacher types the dates and SchoolYears reads them. It stays only as the label of a year with no typed dates, for
     * tests and for an older phone app that sends a label and no dates.
     */
    public static function currentSchoolYear(): string
    {
        $now = now();
        $startYear = $now->month >= 6 ? $now->year : $now->year - 1;

        return "{$startYear}-" . ($startYear + 1);
    }

    /** A query that also reaches archived classes (the Archived list, restoring, erasing a teacher's account). */
    public static function withArchived(): \Illuminate\Database\Eloquent\Builder
    {
        return static::withoutGlobalScope('notArchived');
    }

    /** The classes a teacher archived (or that archiving their account took with it), newest first. */
    public static function archivedOf(int $teacherId): \Illuminate\Database\Eloquent\Collection
    {
        return static::withArchived()->where('teacher_id', $teacherId)->whereNotNull('archived_at')->orderByDesc('archived_at')->get();
    }

    public function isArchived(): bool
    {
        return $this->archived_at !== null;
    }

    /** upcoming, running, moveup, ended or locked, from the dates of this class's school year (typed, or estimated). */
    public function schoolYearState(): string
    {
        return app(SchoolYears::class)->state((int) $this->teacher_id, (string) $this->school_year);
    }

    /** May the teacher do this (an action in config/school_year.php) in this class, given where its school year is today? */
    public function allows(string $action): bool
    {
        return SchoolYears::allows($action, $this->schoolYearState());
    }

    /** Stop a request that asks for something this class's school year does not allow (the same rule the screens use to hide the button). */
    public function ensureAllows(string $action): void
    {
        abort_unless($this->allows($action), 403, match ($this->schoolYearState()) {
            SchoolYears::UPCOMING => 'This school year has not opened yet.',
            SchoolYears::ENDED => 'This school year has ended.',
            SchoolYears::LOCKED => 'This school year is read-only.',
            default => 'Not now.',
        });
    }

    /** A class of a finished school year is a record: it can be read and nothing else. */
    public function isReadOnly(): bool
    {
        return $this->schoolYearState() === SchoolYears::LOCKED;
    }

    /** The classes of the school year a teacher is working in now (in session or moving up; between years the next one or the one just ended). */
    public function scopeCurrentFor($query, int $teacherId)
    {
        return $query->whereIn('school_year', app(SchoolYears::class)->currentLabels($teacherId));
    }

    /** The classes whose school year lets a teacher do this. */
    public function scopeAllowing($query, int $teacherId, string $action)
    {
        return $query->whereIn('school_year', app(SchoolYears::class)->labelsAllowing($teacherId, $action));
    }
}
