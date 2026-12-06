<?php

namespace App\Services;

use App\Models\Activity;
use App\Models\ActivityAssignment;
use App\Models\Learner;
use App\Models\Notification;
use App\Models\SchoolClass;
use App\Models\Teacher;
use App\Models\User;
use App\Support\ClassLevel;
use App\Support\LearnerCode;
use App\Support\SchoolYears;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Making a class, changing it, and putting a learner in it: the rules a Teacher's classes follow, in one place.
 *
 * The website's ClassController and the phone app's Api\TeacherApiController both call this, so the two cannot disagree
 * about who may be added to a class (one grade per class, the reading level guard, the limit on wrong codes, telling the
 * child's guardians). Nothing here knows about views, redirects or JSON: it returns data or throws a ValidationException.
 */
class TeacherClassService
{
    /**
     * A class has no name of its own: it is known by its Section (the `name` column always holds the section).
     *
     * What a new class needs. The grade must be one the Teacher says they handle (Profile), so a forged request cannot open a
     * class for another grade. A class is never edited into "becoming" next year's class (SchoolYear_Addition.txt): every
     * school year is a brand new row, so the school year is only given here, at creation: as the two dates the teacher types
     * (the label is worked out from them) or, for a year they already have and for an older phone app, as the label alone.
     */
    public function createRules(Teacher $teacher): array
    {
        return [
            'grade_level' => ['required', Rule::in($teacher->gradesAllowed())],
            'section' => ['required', 'string', 'max:255'],
            'group_tag' => ['nullable', 'string', 'max:255'],
            'school_year' => ['nullable', 'string', 'max:20', 'required_without_all:starts_on,ends_on'],
            'starts_on' => ['nullable', 'date_format:Y-m-d', 'required_with:ends_on'],
            'ends_on' => ['nullable', 'date_format:Y-m-d', 'required_with:starts_on'],
        ];
    }

    public function createMessages(Teacher $teacher): array
    {
        return [
            'grade_level.in' => 'You handle '.implode(' and ', $teacher->gradesAllowed()).'. Change the grades you handle in Profile to open a class for another grade.',
            'school_year.required_without_all' => 'Pick a school year or type its first and last day.',
            'starts_on.required_with' => 'Type both dates.',
            'ends_on.required_with' => 'Type both dates.',
            'starts_on.date_format' => 'Type both dates.',
            'ends_on.date_format' => 'Type both dates.',
        ];
    }

    /** What changing a class needs. The class's own grade stays allowed even if the Teacher later narrowed the grades they handle, so an old class can still be edited. */
    public function updateRules(Teacher $teacher, SchoolClass $class): array
    {
        return [
            'grade_level' => ['required', Rule::in(array_unique([...$teacher->gradesAllowed(), $class->grade_level]))],
            'section' => ['required', 'string', 'max:255'],
            'group_tag' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function updateMessages(Teacher $teacher): array
    {
        return [
            'grade_level.in' => 'You handle '.implode(' and ', $teacher->gradesAllowed()).'. Change the grades you handle in Profile to use another grade.',
        ];
    }

    /** @param  array<string, mixed>  $validated  already checked with createRules() */
    public function create(Teacher $teacher, array $validated): SchoolClass
    {
        if ($refusal = app(TeacherPlanService::class)->classRefusal($teacher)) {
            throw ValidationException::withMessages(['section' => $refusal]);
        }

        return DB::transaction(function () use ($teacher, $validated) {
            $label = $this->yearFor($teacher, $validated);

            return SchoolClass::create([
                'teacher_id' => $teacher->id,
                'grade_level' => $validated['grade_level'],
                'section' => $validated['section'],
                'group_tag' => $validated['group_tag'] ?? null,
                'school_year' => $label,
                'name' => $validated['section'],
            ]);
        });
    }

    /**
     * The school year label a new class goes into. With two typed dates the year is kept (once per teacher and label, so every class of
     * the year agrees) and the label comes from them. With a label alone the year must be one the teacher has, or an older app's estimate.
     * A year that has not opened its classes any more (ended, read-only) takes no new class.
     *
     * @param  array<string, mixed>  $validated
     */
    private function yearFor(Teacher $teacher, array $validated): string
    {
        $years = app(SchoolYears::class);
        $starts = $validated['starts_on'] ?? null;
        $ends = $validated['ends_on'] ?? null;
        $given = $validated['school_year'] ?? null;

        if ($starts && $ends) {
            $check = $years->check($teacher->id, $starts, $ends);

            if (! $check['ok']) {
                throw ValidationException::withMessages(['ends_on' => $check['message']]);
            }

            $label = $check['label'];

            if ($given && $given !== $label) {
                throw ValidationException::withMessages(['ends_on' => "These dates make SY {$label}."]);
            }

            $typed = $years->typed($teacher->id, $label);

            if ($typed && ($typed['start']->toDateString() !== $starts || $typed['end']->toDateString() !== $ends)) {
                throw ValidationException::withMessages(['ends_on' => "SY {$label} has other dates. Pick it from the list, or change its dates."]);
            }

            if (! $typed) {
                $years->save($teacher->id, $starts, $ends);
            }
        } else {
            $label = (string) $given;

            if (! preg_match('/^(\d{4})-(\d{4})$/', $label, $m) || (int) $m[2] !== (int) $m[1] + 1) {
                throw ValidationException::withMessages(['school_year' => 'Pick a school year.']);
            }
        }

        if (! SchoolYears::allows('manage', $years->state($teacher->id, $label))) {
            throw ValidationException::withMessages(['school_year' => 'A class cannot be opened in this school year.']);
        }

        return $label;
    }

    /** Change the first and last day of one of a teacher's school years. Every class of that year follows. */
    public function changeYearDates(Teacher $teacher, string $label, string $startsOn, string $endsOn): array
    {
        $years = app(SchoolYears::class);

        abort_unless($years->labels($teacher->id)->contains($label), 404);

        $years->save($teacher->id, $startsOn, $endsOn, $label);

        return $years->summary($teacher->id, $label);
    }

    /**
     * Saves a class's new details. A class holds ONE grade, so its grade cannot be changed under learners who would no
     * longer fit it (that would quietly merge grades). Nobody is moved or removed: the Teacher is told who is in the way.
     *
     * @param  array<string, mixed>  $validated  already checked with updateRules()
     */
    public function update(SchoolClass $class, array $validated): SchoolClass
    {
        $outOfPlace = $class->learners()->get()->reject(fn (Learner $l) => (new SchoolClass(['grade_level' => $validated['grade_level']]))->acceptsGrade($l->grade_level));

        if ($outOfPlace->isNotEmpty()) {
            $names = $outOfPlace->take(3)->map(fn (Learner $l) => "{$l->first_name} ({$l->grade_level})")->implode(', ');
            $more = $outOfPlace->count() > 3 ? ' and '.($outOfPlace->count() - 3).' more' : '';

            throw ValidationException::withMessages([
                'grade_level' => "{$names}{$more} would no longer fit: a {$validated['grade_level']} class is only for {$validated['grade_level']} learners. Move them to a class of their own grade first, then change this.",
            ]);
        }

        $class->update([...$validated, 'name' => $validated['section']]);

        return $class;
    }

    /**
     * Put a learner in a class from a Learner Code, typed or scanned (the only way a Teacher connects to a learner).
     *
     * Every code starts with TB, so a Teacher only types the last 5 characters (the 4 digits and check digit of TB26-48293,
     * or the 5 digits of an older TB-12345); a whole code is accepted too. A wrong code is limited per teacher: the last 5
     * characters are only about ten thousand possibilities, and a teacher who tried them all would see every unenrolled
     * child's name. A learner already in a class cannot be joined elsewhere, and the class's grade and general reading level
     * must fit (ClassLevel::joinRefusal). The child's guardians are told, so a child is never added without them knowing.
     *
     * @return array{ok: true, learner: Learner}|array{ok: false, message: string, reason: string}
     */
    public function join(User $user, Teacher $teacher, SchoolClass $class, string $typed): array
    {
        $found = $this->resolve($teacher, $class, $typed);

        if (! $found['ok']) {
            return $found;
        }

        $learner = $found['learner'];
        $learner->update(['class_id' => $class->id]);

        Notification::notifyForLearner(
            $learner,
            Notification::TYPE_CLASS_JOINED,
            "{$learner->first_name} was added to the class \"{$class->name}\" by {$user->first_name} {$user->last_name}".($teacher->school_name ? " ({$teacher->school_name})" : '').'.',
            includeTeacher: false
        );

        return ['ok' => true, 'learner' => $learner];
    }

    /**
     * The same answer join() would give, without adding anyone: the window and the phone app ask this as the code is typed, so
     * the Add button stays off (with the reason in words) until the code can really be added. It never says who the learner is when
     * the answer is yes, and every refusal counts toward a limit, so it cannot be used to look children up by guessing codes.
     * join() asks again itself, so nothing depends on this having been called.
     *
     * @return array{ok:bool, message:string, reason?:string}
     */
    public function check(Teacher $teacher, SchoolClass $class, string $typed): array
    {
        $found = $this->resolve($teacher, $class, $typed);

        if (! $found['ok']) {
            return ['ok' => false, 'message' => $found['message'], 'reason' => $found['reason']];
        }

        return ['ok' => true, 'message' => "This code can be added to {$class->name}. Press Add to class."];
    }

    /**
     * Everything that decides whether a typed or scanned code can be added to this class. The shared body of join() and check().
     *
     * @return array{ok:true, learner:Learner}|array{ok:false, message:string, reason:string}
     */
    private function resolve(Teacher $teacher, SchoolClass $class, string $typed): array
    {
        $joinKey = 'join-learner|teacher:'.$teacher->id;
        // Refusals that name a child (wrong grade, too high a level, already in a class) count too, so a teacher cannot walk through
        // codes and read children's first names out of the refusals. A real teacher meets one of these now and then, never twenty.
        $refusedKey = 'join-refused|teacher:'.$teacher->id;

        foreach ([[$joinKey, 10, 'that did not match'], [$refusedKey, 20, 'that could not be added']] as [$key, $max, $what]) {
            if (RateLimiter::tooManyAttempts($key, $max)) {
                $minutes = (int) ceil(RateLimiter::availableIn($key) / 60);

                return ['ok' => false, 'reason' => 'limit', 'message' => "Too many codes {$what}. Please wait {$minutes} ".($minutes === 1 ? 'minute' : 'minutes').' and try again.'];
            }
        }

        // A plan holds so many learners (TeacherPlanService). Asked first, so a full plan never reads anybody's code.
        if ($refusal = app(TeacherPlanService::class)->seatRefusal($teacher)) {
            return ['ok' => false, 'reason' => 'seats', 'message' => $refusal];
        }

        $typed = trim($typed);
        $tail = strtoupper(preg_replace('/^TB[0-9]{0,2}-?/i', '', preg_replace('/\s+/', '', $typed)));

        if (! LearnerCode::looksLikeCode($typed) && ! preg_match('/^[A-Z0-9]{5}$/', $tail)) {
            return ['ok' => false, 'reason' => 'format', 'message' => 'Type the last 5 characters of the Learner Code, like 48293.'];
        }

        $matches = LearnerCode::matching(LearnerCode::looksLikeCode($typed) ? $typed : $tail);

        if ($matches->count() > 1) {
            return ['ok' => false, 'reason' => 'ambiguous', 'message' => 'More than one learner ends in those characters. Type the whole code, like TB26-48293.'];
        }

        $learner = $matches->first();

        if (! $learner) {
            RateLimiter::hit($joinKey, 900);

            return ['ok' => false, 'reason' => 'unknown', 'message' => 'No learner found with that code. Check it and try again.'];
        }

        if ($learner->class_id !== null) {
            RateLimiter::hit($joinKey, 900);

            return ['ok' => false, 'reason' => 'enrolled', 'message' => 'This learner is already enrolled in a class.'];
        }

        // A class holds one grade, and is taught at one general level: a learner of another grade, or one who already
        // reads well above the class, cannot be added (typed or scanned, the same answer).
        if ($refusal = ClassLevel::joinRefusal($teacher, $class, $learner)) {
            RateLimiter::hit($refusedKey, 3600);

            return ['ok' => false, 'reason' => $class->acceptsGrade($learner->grade_level) ? 'level' : 'grade', 'message' => $refusal];
        }

        return ['ok' => true, 'learner' => $learner];
    }

    /**
     * Where a learner can be moved: this Teacher's OTHER classes of the same school year that take the learner's grade. A class holds
     * one grade, so a child is only ever offered classes of their own grade.
     *
     * @return Collection<int, SchoolClass>
     */
    public function moveTargets(Teacher $teacher, SchoolClass $class, Learner $learner): Collection
    {
        return SchoolClass::where('teacher_id', $teacher->id)
            ->where('school_year', $class->school_year)
            ->where('id', '!=', $class->id)
            ->orderBy('name')
            ->get()
            ->filter(fn (SchoolClass $other) => $other->acceptsGrade($learner->grade_level))
            ->values();
    }

    /**
     * Move a learner to another of this Teacher's classes in the same school year. The system only suggests this (the level check on
     * the roster); the Teacher decides. The learner's own grade is not touched: moving a strong reader to a higher class is a teaching
     * decision, not a promotion. The same grade and reading level rules as joining apply (ClassLevel::joinRefusal).
     *
     * @throws ValidationException with the message under `to_class_id`
     */
    public function move(Teacher $teacher, SchoolClass $class, Learner $learner, int $toClassId): SchoolClass
    {
        abort_if($class->teacher_id !== $teacher->id, 403);
        $class->ensureAllows('manage');
        abort_if($learner->class_id !== $class->id, 404);

        $target = SchoolClass::where('teacher_id', $teacher->id)
            ->where('school_year', $class->school_year)
            ->where('id', '!=', $class->id)
            ->find($toClassId);

        if (! $target) {
            throw ValidationException::withMessages(['to_class_id' => 'Choose one of your other classes.']);
        }

        if ($refusal = ClassLevel::joinRefusal($teacher, $target->loadMissing('learners'), $learner)) {
            throw ValidationException::withMessages(['to_class_id' => $refusal]);
        }

        $learner->update(['class_id' => $target->id]);

        return $target;
    }

    /**
     * Take a learner out of a class. The learner is NOT deleted: the account, the readings, the reading level and the family's links all
     * stay, exactly as when a teacher releases a child for promotion (TeacherPromotionService::release). The child just has no class, so
     * what was given to the class or to its reading groups stops reaching them (what was given to the learner directly still does), and
     * the Learner Code can be used again to add them to this class or another of their grade. Deleting a CHILD is for the guardians and
     * the Admin (DataErasureService), never for a teacher. The guardians are told, so a child never leaves a class without them knowing.
     * A class of a read-only school year is a locked record and cannot lose a learner.
     */
    public function removeLearner(User $user, Teacher $teacher, SchoolClass $class, Learner $learner): void
    {
        abort_if($class->teacher_id !== $teacher->id, 403);
        $class->ensureAllows('manage');
        abort_if($learner->class_id !== $class->id, 404);

        DB::transaction(function () use ($user, $teacher, $class, $learner) {
            $learner->update(['class_id' => null]);
            $this->tellGuardiansLeft($user, $teacher, $class, $learner, 'was taken out of');
        });
    }

    /**
     * What deleting this class would change, counted for the window to show BEFORE the button is pressed: the learners who would be
     * released and the activities given to this class itself (or to one of its reading groups) that would go with it. An activity given
     * through a focus group stays, because that group is shared with the Teacher's other classes.
     *
     * @return array{learners: int, activities: int}
     */
    public function deletionImpact(SchoolClass $class): array
    {
        return [
            'learners' => $class->learners()->count(),
            'activities' => ActivityAssignment::where('class_id', $class->id)->distinct()->count('activity_id'),
        ];
    }

    /**
     * Delete a class. An EMPTY class is simply removed. A class that still has learners is only deleted when the Teacher types its name
     * (the "force"): every learner is released first, not deleted, exactly as removeLearner() does, and every guardian is told. The
     * assignments made to the class itself go with it, and nothing else points at them (a reading is kept with the child, not the class).
     * A promotion record that names the class keeps the history and just forgets the class (the foreign key sets it to null).
     * A class of a read-only school year is a locked record and is never deleted. Returns how many learners were released.
     *
     * @throws ValidationException with the message under `confirm_name`
     */
    public function delete(User $user, Teacher $teacher, SchoolClass $class, ?string $typedName): int
    {
        abort_if($class->teacher_id !== $teacher->id, 403);
        $class->ensureAllows('delete');

        $learners = $class->learners()->get();

        if ($learners->isNotEmpty() && ! $this->sameName($typedName, $class->name)) {
            $n = $learners->count();

            throw ValidationException::withMessages([
                'confirm_name' => "Type the section exactly as it is written, {$class->name}, to delete the class and release {$n} ".($n === 1 ? 'learner' : 'learners').'.',
            ]);
        }

        DB::transaction(function () use ($user, $teacher, $class, $learners) {
            foreach ($learners as $learner) {
                $learner->update(['class_id' => null]);
                $this->tellGuardiansLeft($user, $teacher, $class, $learner, 'is no longer in');
            }

            ActivityAssignment::where('class_id', $class->id)->delete();
            // A basis recorded as "written for this class" would point at nothing, and an id can be reused: let go of it.
            DB::table('activity_generations')->where('class_id', $class->id)->update(['class_id' => null]);

            $class->delete();
        });

        return $learners->count();
    }

    /** The same name, ignoring capital letters and the spaces around and between the words, so a careful typist is not refused for a slip of case. */
    private function sameName(?string $typed, string $name): bool
    {
        $clean = fn (string $s) => mb_strtolower(trim(preg_replace('/\s+/u', ' ', $s)));

        return $typed !== null && $clean($typed) !== '' && $clean($typed) === $clean($name);
    }

    /** One short sentence to every guardian of the child, who already read the same kind of sentence when the child was added. */
    private function tellGuardiansLeft(User $user, Teacher $teacher, SchoolClass $class, Learner $learner, string $phrase): void
    {
        Notification::notifyForLearner(
            $learner,
            Notification::TYPE_CLASS_LEFT,
            "{$learner->first_name} {$phrase} the class \"{$class->name}\" ({$user->first_name} {$user->last_name}".($teacher->school_name ? ", {$teacher->school_name}" : '').'). '."{$learner->first_name}'s account, readings and reading level are not changed.",
            includeTeacher: false
        );
    }

    /**
     * What each class has been given: activities assigned to the class itself, and ones assigned
     * to a group tag the class carries. Only Approved activities count. A class assignment wins
     * over a group one for the same activity.
     *
     * @return array<int, Collection<int, array{activity: Activity, via: string, tag: ?string, on: mixed}>>
     */
    public function activitiesByClass(int $teacherId, Collection $classes): array
    {
        $assignments = ActivityAssignment::where('assigned_by_teacher_id', $teacherId)
            ->where(fn ($q) => $q->whereNotNull('class_id')->orWhereNotNull('group_tag'))
            ->with('activity')
            ->orderBy('assigned_at')
            ->get()
            ->filter(fn (ActivityAssignment $a) => $a->activity && $a->activity->status === 'Approved');

        $byClass = [];

        foreach ($classes as $class) {
            $rows = collect();

            foreach ($assignments as $a) {
                if ($a->class_id === $class->id && $a->reading_band === null) {
                    $rows->put($a->activity_id.'|', ['activity' => $a->activity, 'via' => 'class', 'tag' => null, 'band' => null, 'on' => $a->assigned_at]);
                } elseif ($a->class_id === $class->id) {
                    $rows->put($a->activity_id.'|'.$a->reading_band, ['activity' => $a->activity, 'via' => 'band', 'tag' => null, 'band' => $a->reading_band, 'on' => $a->assigned_at]);
                } elseif ($class->group_tag && $a->group_tag === $class->group_tag && ! $rows->has($a->activity_id.'|')) {
                    $rows->put($a->activity_id.'|', ['activity' => $a->activity, 'via' => 'group', 'tag' => $a->group_tag, 'band' => null, 'on' => $a->assigned_at]);
                }
            }

            // Given to the whole class (or through a focus group) already covers a reading group.
            $rows = $rows->reject(fn ($row, $key) => $row['via'] === 'band' && $rows->has($row['activity']->id.'|'));

            $byClass[$class->id] = $rows->values();
        }

        return $byClass;
    }
}
