<?php

namespace App\Http\Controllers;

use App\Models\Activity;
use App\Models\ActivityAssignment;
use App\Models\Learner;
use App\Models\PersonalWordBank;
use App\Services\MyWords;
use App\Models\SchoolClass;
use App\Services\ActivitySuggestions;
use App\Services\TeacherClassService;
use App\Support\ActivityFit;
use App\Support\GradeMatch;
use App\Support\ReadingLevel;
use App\Support\SchoolYears;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ClassController extends Controller
{
    public function __construct(private readonly TeacherClassService $classes) {}

    /**
     * Class Management — Teacher Actor Prompt, Step 6.
     * Viewable by a Pending Teacher (locked/explained) or an Active one
     * (full access) — the 'teacher.active' middleware only guards the
     * mutating routes, not this one, per the Admin Actor Prompt's rule
     * that approval gates "touching real students," not visibility.
     */
    public function index(Request $request): View
    {
        $teacher = $request->user()->teacher;
        $years = app(SchoolYears::class);
        $currentSchoolYear = $years->primaryLabel($teacher->id);

        // The years the teacher has: the ones they typed dates for and the ones their classes belong to. A new year is made by typing its
        // dates in the New class window, so nothing is offered that the teacher did not make (no guessed "next year").
        $availableYears = $years->labels($teacher->id);
        if ($availableYears->isEmpty()) {
            $availableYears = collect([$currentSchoolYear]);
        }

        $selectedYear = $request->query('school_year', $currentSchoolYear);
        if (! $availableYears->contains($selectedYear)) {
            $selectedYear = $availableYears->contains($currentSchoolYear) ? $currentSchoolYear : $availableYears->first();
        }

        $yearInfo = $years->summary($teacher->id, $selectedYear);
        $yearInfos = $availableYears->mapWithKeys(fn (string $y) => [$y => $years->summary($teacher->id, $y)]);

        $classes = SchoolClass::where('teacher_id', $teacher->id)
            ->where('school_year', $selectedYear)
            ->with(['learners.promotionRecords.releasedFromClass', 'learners.readingSessions', 'learners.readingChecks'])
            ->orderBy('name')
            ->get();

        // What the teacher may still do in this year comes from its dates (App\Support\SchoolYears): change classes, give activities,
        // release learners. A year that is read-only (or has ended) shows its classes and nothing to change.
        $isPastYear = ! $yearInfo['can']['manage'];
        $canAssign = $yearInfo['can']['assign'];

        $approved = Activity::where('created_by_teacher_id', $teacher->id)
            ->where('status', 'Approved')
            ->orderBy('grade_level')
            ->orderBy('title')
            ->get();

        $classActivities = $this->classes->activitiesByClass($teacher->id, $classes);

        // What the class cards and windows show about reading levels: the level mix, the reading
        // groups made automatically from each learner's latest level, the level-check flags and
        // the suggested activities. All computed here, read only; nothing is assigned by it.
        $suggestions = app(ActivitySuggestions::class);
        $insights = [];
        foreach ($classes as $c) {
            $groups = ReadingLevel::groups($c->learners);
            $hasLevels = collect($groups)->contains(fn ($g) => $g->isNotEmpty());
            $insights[$c->id] = [
                'mix' => ReadingLevel::mix($c->learners),
                'groups' => $groups,
                'flags' => ReadingLevel::levelChecks($c->learners),
                'hasLevels' => $hasLevels,
                'suggestions' => (! $canAssign || ! $hasLevels) ? [] : collect($groups)
                    ->map(fn ($g, $key) => $g->isEmpty() ? collect() : $suggestions->forGroup($teacher, $c, $key, $g))
                    ->all(),
                'starter' => (! $canAssign || $hasLevels) ? collect() : $suggestions->starterForClass($teacher, $c),
            ];
        }

        // What the page's script needs: the find box's index, and the assign dropdown's choices
        // (an activity a class already has, directly or through its group, is not offered again).
        $clientData = [
            'classes' => $classes->map(fn ($c) => ['id' => $c->id, 'name' => $c->name, 'grade' => $c->grade_level, 'section' => $c->section, 'tag' => (string) $c->group_tag, 'sy' => $c->school_year])->values(),
            'learners' => $classes->flatMap(fn ($c) => $c->learners->map(fn ($l) => [
                'id' => $l->id, 'name' => $l->first_name.' '.$l->last_name, 'code' => $l->learner_code,
                'classId' => $c->id, 'className' => $c->name, 'sy' => $c->school_year,
            ]))->values(),
            'approved' => $approved->map(function (Activity $a) use ($classes, $canAssign) {
                // How this activity fits each class (only when it is not a plain fit), so the Assign window can say so
                // before the button is pressed. The server checks again when it is pressed.
                $fit = [];
                if ($canAssign) {
                    foreach ($classes as $c) {
                        $f = GradeMatch::forAudience($a, $c->learners, 'this class', [$c]);
                        if (in_array($f['verdict'], [ActivityFit::BLOCKED, ActivityFit::CAUTION], true)) {
                            $fit[$c->id] = ['v' => $f['verdict'], 'n' => $f['note']];
                        }
                    }
                }

                return [
                    'id' => $a->id, 'title' => $a->title, 'tier' => $a->difficulty_tier, 'grade' => $a->grade_level,
                    'type' => $a->typeLabel(), 'words' => $a->word_count, 'passage' => $a->passage_text,
                    'long' => config("activity_levels.info.{$a->difficulty_tier}.long"),
                    'fit' => (object) $fit,
                ];
            })->values(),
            'taken' => collect($classActivities)->map(fn ($rows) => $rows->map(fn ($r) => $r['activity']->id)->values())->all(),
        ];

        return view('teacher.classes.index', [
            'clientData' => $clientData,
            'teacher' => $teacher,
            'classes' => $classes,
            'archivedClasses' => SchoolClass::archivedOf($teacher->id),
            'availableYears' => $availableYears,
            'selectedYear' => $selectedYear,
            'currentSchoolYear' => $currentSchoolYear,
            'isCurrentYear' => $selectedYear === $currentSchoolYear,
            'isPastYear' => $isPastYear,
            'canAssign' => $canAssign,
            'yearInfo' => $yearInfo,
            'yearInfos' => $yearInfos,
            'classActivities' => $classActivities,
            'insights' => $insights,
            'approvedActivities' => $approved,
            'levelInfo' => config('activity_levels.info'),
            'openClassId' => (int) $request->query('open', 0),
            'openTab' => (in_array($request->query('tab'), ['learners', 'groups', 'acts'], true) || preg_match('/^learner-\d+$/', (string) $request->query('tab')))
                ? $request->query('tab') : 'learners',
        ]);
    }

    /**
     * Guarded by 'teacher.active' middleware — a Pending Teacher's request
     * never reaches this method; EnsureTeacherIsActive rejects it first.
     * A Class is never edited into "becoming" next year's class — every
     * school year is always a brand-new row (SchoolYear_Addition.txt).
     */
    public function store(Request $request): RedirectResponse
    {
        $teacher = $request->user()->teacher;

        $validated = $request->validate($this->classes->createRules($teacher), $this->classes->createMessages($teacher));

        $class = $this->classes->create($teacher, $validated);

        return redirect()
            ->route('teacher.classes.index', ['school_year' => $class->school_year])
            ->with('status', "Class \"{$class->name}\" created.");
    }

    /**
     * Edit an existing class — Teacher Actor Prompt Step 6: a school year
     * can be changed until it ends (then it can only be read, and its dates and classes deleted).
     * School Year itself is deliberately not editable here — a Class is
     * never edited into "becoming" next year's class (Step 6), so changing
     * years means creating a new Class via store(), not updating this one.
     * Guarded by 'teacher.active' middleware plus an explicit ownership +
     * school-year check here, since route-model binding alone doesn't stop
     * a Teacher from passing another Teacher's class ID.
     */
    public function update(Request $request, SchoolClass $class): RedirectResponse
    {
        $teacher = $request->user()->teacher;

        abort_if($class->teacher_id !== $teacher->id, 403);
        $class->ensureAllows('manage');

        $validated = $request->validate($this->classes->updateRules($teacher, $class), $this->classes->updateMessages($teacher));

        $this->classes->update($class, $validated);

        return $this->backToClass($class, 'learners')->with('status', "Class \"{$class->name}\" updated.");
    }

    /**
     * Join a Learner — Teacher Actor Prompt Step 6: "input learnerCode +
     * target Class... the ONLY way a Teacher connects to a Learner."
     * A Learner already in a class (class_id not null) can't be joined
     * again elsewhere — the actor prompt's exact validation rule.
     *
     * Every code starts with TB-, so the window only asks for the last 5 characters; a whole
     * pasted code (TB-12345) is accepted too.
     */
    public function joinLearner(Request $request, SchoolClass $class): RedirectResponse|JsonResponse
    {
        $teacher = $request->user()->teacher;

        abort_if($class->teacher_id !== $teacher->id, 403);
        $class->ensureAllows('manage');

        $validated = $request->validate([
            'learner_code' => ['required', 'string'],
        ], [
            'learner_code.required' => 'Type the last 5 characters of the Learner Code.',
        ]);

        // The rules (the last 5 characters or a whole code, the limit on wrong codes, one grade per class, the reading level
        // guard, telling the guardians) live in TeacherClassService, which the phone app calls too.
        $result = $this->classes->join($request->user(), $teacher, $class, $validated['learner_code']);

        if (! $result['ok']) {
            return $this->joinFailure($request, $result['message']);
        }

        $learner = $result['learner'];

        // The QR scanner adds a whole class in one go and reads this answer instead of following a redirect.
        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'name' => "{$learner->first_name} {$learner->last_name}", 'code' => $learner->learner_code, 'learnerId' => $learner->id]);
        }

        // Open the new learner's own page straight away: what the parent shared and where the child reads now.
        return $this->backToClass($class, 'learner-'.$learner->id)
            ->with('status', "{$learner->first_name} {$learner->last_name} added to \"{$class->name}\". Here is what the parent shared.");
    }

    /**
     * Asked as a code is typed in the Add learner window: can this code be added to this class? The answer is only yes or no with the
     * reason in words, never the child's name when it is yes (TeacherClassService::check). Nothing is changed.
     */
    public function checkLearner(Request $request, SchoolClass $class): JsonResponse
    {
        $teacher = $request->user()->teacher;

        abort_if($class->teacher_id !== $teacher->id, 403);
        $class->ensureAllows('manage');

        $validated = $request->validate(['learner_code' => ['required', 'string', 'max:30']]);

        $class->loadMissing('learners');

        return response()->json($this->classes->check($teacher, $class, $validated['learner_code']));
    }

    /** A refused code: back to the form with the message, or a JSON answer for the scanner. */
    private function joinFailure(Request $request, string $message): RedirectResponse|JsonResponse
    {
        if ($request->expectsJson()) {
            return response()->json(['ok' => false, 'message' => $message], 422);
        }

        return back()->withErrors(['learner_code' => $message])->withInput();
    }

    /**
     * Assign one of the Teacher's Approved activities to this whole class, from the class window.
     * The same record (an ActivityAssignment with a class_id) the Activities screen's Assign
     * creates, so the Learner side needs nothing new: every learner in the class can read it.
     */
    public function assignActivity(Request $request, SchoolClass $class): RedirectResponse
    {
        $teacher = $request->user()->teacher;

        abort_if($class->teacher_id !== $teacher->id, 403);
        $class->ensureAllows('assign');

        $validated = $request->validate([
            // A reading group of this class (made automatically from reading levels): only the
            // learners who are in that group are given the activity. Left out, the whole class
            // gets it, including learners who join later.
            'reading_band' => ['nullable', Rule::in(array_keys(ReadingLevel::GROUPS))],
            // Suggestions on the Activities page send the teacher back there instead of here.
            'return' => ['nullable', Rule::in(['activities'])],
            'activity_id' => ['required', 'integer'],
        ], [
            'activity_id.required' => 'Choose an activity to assign.',
        ]);
        $band = $validated['reading_band'] ?? null;

        // The rules (not given twice, can the learners read it, the reading group) live in TeacherActivityService, which the phone
        // app calls too.
        $done = app(\App\Services\TeacherActivityService::class)->assignToClass($teacher, $class, (int) $validated['activity_id'], $band);

        if ($done['blocked'] !== null) {
            if (($validated['return'] ?? null) === 'activities') {
                return redirect()->route('teacher.activities.index', ['tab' => 'mine'])->with('classError', $done['blocked']);
            }

            throw ValidationException::withMessages(['activity_id' => $done['blocked']]);
        }

        $message = $done['message'];

        if (($validated['return'] ?? null) === 'activities') {
            return redirect()->route('teacher.activities.index', ['tab' => 'mine'])->with('status', $message);
        }

        return $this->backToClass($class, $band ? 'groups' : 'acts')->with('status', $message);
    }

    /**
     * Move a learner to another of this Teacher's classes in the same school year. The system only
     * suggests this (the level check on the roster); the Teacher decides. The learner's own grade
     * is not touched: moving a strong reader to a higher class is a teaching decision, not a promotion.
     */
    public function moveLearner(Request $request, SchoolClass $class, Learner $learner): RedirectResponse
    {
        $teacher = $request->user()->teacher;

        $validated = $request->validate(['to_class_id' => ['required', 'integer']], [
            'to_class_id.required' => 'Choose the class to move to.',
        ]);

        $target = $this->classes->move($teacher, $class, $learner, (int) $validated['to_class_id']);

        return $this->backToClass($class, 'learners')->with('status', "{$learner->first_name} {$learner->last_name} moved to \"{$target->name}\".");
    }

    /**
     * Take a learner out of this class (the trash button in the learner's window). The child is not deleted; see
     * TeacherClassService::removeLearner for exactly what stays and who is told.
     */
    public function removeLearner(Request $request, SchoolClass $class, Learner $learner): RedirectResponse
    {
        $user = $request->user();

        $this->classes->removeLearner($user, $user->teacher, $class, $learner);

        return $this->backToClass($class, 'learners')->with('status', "{$learner->first_name} {$learner->last_name} was taken out of \"{$class->name}\". Their account and readings stay with their family, and their parents were told. Add them again any time with their Learner Code.");
    }

    /**
     * Archive a class (the archive button in the class window). Nothing is deleted: the class is hidden and kept with its history, its
     * learners leave it (they stay with their families) and can be added again by code; see TeacherClassService::archive.
     */
    public function archive(Request $request, SchoolClass $class): RedirectResponse
    {
        $user = $request->user();

        $name = $class->name;
        $year = $class->school_year;
        $released = $this->classes->archive($user, $user->teacher, $class);

        $message = $released === 0
            ? "\"{$name}\" is archived."
            : "\"{$name}\" is archived. {$released} ".($released === 1 ? 'learner was' : 'learners were').' taken out of it, and their parents were told.';

        return redirect()->route('teacher.classes.index', ['school_year' => $year])->with('status', $message);
    }

    /** Bring an archived class back. Its learners are added again with their codes. */
    public function restore(Request $request, int $classId): RedirectResponse
    {
        $user = $request->user();
        $class = $this->classes->restore($user->teacher, $classId);

        return redirect()->route('teacher.classes.index', ['school_year' => $class->school_year])->with('status', "\"{$class->name}\" is back. Add its learners again with their codes.");
    }

    /**
     * Change the first and last day of a school year (the "Edit dates" window). Every class of that year follows, and so does what the
     * year allows (SchoolYears). A refusal comes back under `ends_on`, next to the field.
     */
    public function changeYearDates(Request $request, string $label): RedirectResponse
    {
        $teacher = $request->user()->teacher;

        $validated = $request->validate([
            'starts_on' => ['required', 'date_format:Y-m-d'],
            'ends_on' => ['required', 'date_format:Y-m-d'],
        ], [
            'starts_on.required' => 'Type both dates.',
            'ends_on.required' => 'Type both dates.',
            'starts_on.date_format' => 'Type both dates.',
            'ends_on.date_format' => 'Type both dates.',
        ]);

        $this->classes->changeYearDates($teacher, $label, $validated['starts_on'], $validated['ends_on']);

        return redirect()->route('teacher.classes.index', ['school_year' => $label])->with('status', "Dates saved for SY {$label}.");
    }

    /** Would these dates be kept? Asked as they are typed, so a slip is said at once. Nothing is saved. */
    public function checkYearDates(Request $request): JsonResponse
    {
        $keep = $request->query('school_year');

        return response()->json(app(SchoolYears::class)->check(
            $request->user()->teacher->id,
            $request->query('starts_on'),
            $request->query('ends_on'),
            is_string($keep) && $keep !== '' ? $keep : null,
        ));
    }

    /** Back to the Classes screen with the same class window open again, on the right tab. */
    /** Take a word off a learner's "My words" list (it was heard wrong, or should not be practised). It stays removed until undone. */
    public function removeWord(Request $request, SchoolClass $class, Learner $learner, PersonalWordBank $entry, MyWords $words): RedirectResponse
    {
        $this->guardWord($request, $class, $learner, $entry);
        $words->remove($entry);

        return $this->backToClass($class, 'learner-'.$learner->id)->with('status', "\"{$entry->word}\" was removed from {$learner->first_name}'s words.");
    }

    public function restoreWord(Request $request, SchoolClass $class, Learner $learner, PersonalWordBank $entry, MyWords $words): RedirectResponse
    {
        $this->guardWord($request, $class, $learner, $entry);
        $words->restore($entry);

        return $this->backToClass($class, 'learner-'.$learner->id)->with('status', "\"{$entry->word}\" is back in {$learner->first_name}'s words.");
    }

    private function guardWord(Request $request, SchoolClass $class, Learner $learner, PersonalWordBank $entry): void
    {
        abort_if($class->teacher_id !== $request->user()->teacher->id, 403);
        $class->ensureAllows('manage');
        abort_if($learner->class_id !== $class->id || $entry->learner_id !== $learner->id, 404);
    }

    private function backToClass(SchoolClass $class, string $tab): RedirectResponse
    {
        return redirect()->route('teacher.classes.index', [
            'school_year' => $class->school_year,
            'open' => $class->id,
            'tab' => $tab,
        ]);
    }
}
