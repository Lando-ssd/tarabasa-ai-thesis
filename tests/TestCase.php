<?php

namespace Tests;

use App\Models\SchoolClass;
use App\Models\Teacher;
use App\Models\TeacherSchoolYear;
use App\Support\SchoolYears;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // The words the app itself teaches are worked out once per process; each test has its own database, so start from scratch.
        \App\Support\KnownWords::forget();
        \App\Models\PracticeTopic::forgetOptions();
    }

    /**
     * Type a teacher's school year the way a teacher would (the two dates). Without it a class's year is only estimated (1 June to 31 May),
     * which is what most tests want; the ones about the dates call this.
     */
    protected function typeYear(Teacher $teacher, string $label, string $startsOn, string $endsOn): TeacherSchoolYear
    {
        return TeacherSchoolYear::updateOrCreate(['teacher_id' => $teacher->id, 'label' => $label], ['starts_on' => $startsOn, 'ends_on' => $endsOn]);
    }

    /** Put a teacher's school year (by default the one the test classes use) in its move-up window: its last days, when learners can be released. */
    protected function moveUpWindow(Teacher $teacher, ?string $label = null): void
    {
        $end = SchoolYears::today()->addDays(10);

        $this->typeYear($teacher, $label ?? SchoolClass::currentSchoolYear(), $end->subDays(290)->toDateString(), $end->toDateString());
    }
}
