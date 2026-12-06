<?php

namespace App\Models;

use App\Support\SchoolYears;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The two dates a teacher typed for one of their school years (for example SY 2026-2027: 8 Jun 2026 to 8 Apr 2027). A class
 * only keeps the label ("2026-2027"); the dates live here, once per teacher and label, so every class of that year agrees.
 * A teacher with no row for a label has an estimated year (see SchoolYears::year). Read the states from App\Support\SchoolYears.
 */
class TeacherSchoolYear extends Model
{
    protected $table = 'school_years';

    protected $fillable = ['teacher_id', 'label', 'starts_on', 'ends_on'];

    protected $casts = [
        'starts_on' => 'date:Y-m-d',
        'ends_on' => 'date:Y-m-d',
    ];

    protected static function booted(): void
    {
        // The dates are read many times on one page, so SchoolYears remembers them for the request; a change makes it forget.
        static::saved(fn () => app(SchoolYears::class)->forget());
        static::deleted(fn () => app(SchoolYears::class)->forget());
    }

    public function teacher(): BelongsTo
    {
        return $this->belongsTo(Teacher::class);
    }
}
