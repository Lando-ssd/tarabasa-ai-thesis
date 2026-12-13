<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Activity;
use App\Models\Learner;
use App\Models\PersonalWordBank;
use App\Models\ReadingCheck;
use App\Models\SchoolClass;
use App\Services\TeacherAlerts;
use App\Services\MyWords;
use App\Services\TeacherClassService;
use App\Services\WordBank;
use App\Support\CheckRecord;
use App\Support\ClassLevel;
use App\Support\LearnerProfile;
use App\Support\ReadingLevel;
use App\Support\SchoolYears;
use App\Support\TeacherNav;
use App\Support\TeacherRoster;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The phone app's Teacher screens. Thin JSON wrappers over the same services and support classes the website's Teacher
 * pages use (TeacherClassService, TeacherAlerts, ReadingLevel, ClassLevel, LearnerProfile), so the two cannot disagree.
 *
 * Reading is open to a Pending Teacher (approval gates "touching real students", not looking around), exactly like the
 * website; every route that changes something carries 'teacher.active' (see routes/api.php), which answers a Pending
 * Teacher with a JSON 403 and the website's own wording.
 */
class TeacherApiController extends Controller
{
    public function __construct(private readonly TeacherClassService $classes) {}

    /** Home: who needs attention and the numbers behind "Waiting for you". */
    public function home(Request $request): JsonResponse
    {
        $user = $request->user();
        $teacher = $user->teacher;

        $support = app(TeacherAlerts::class)->forTeacher($teacher, withSuggestions: false)->where('kind', 'support')->values();
        $activities = Activity::where('created_by_teacher_id', $teacher->id)->get(['id', 'status']);
        $years = app(SchoolYears::class);
        $classes = SchoolClass::where('teacher_id', $teacher->id)->currentFor($teacher->id)->withCount('learners')->get();
        $counts = TeacherNav::counts($user);

        return response()->json([
            'schoolYear' => $years->primaryLabel($teacher->id),
            'counts' => [
                'classes' => $classes->count(),
                'learners' => (int) $classes->sum('learners_count'),
                'activities' => $activities->count(),
                'approved' => $activities->where('status', 'Approved')->count(),
                'drafts' => $activities->where('status', 'Draft')->count(),
                'alerts' => $counts['unread'],
                'news' => $counts['news'],
                'claim' => $counts['claim'],
                'credits' => app(\App\Services\TeacherPlanService::class)->creditsLeft($teacher),
            ],
            // One line per child who needs support, the same words as the website's banner.
            'needsSupport' => $support->take(3)->map(fn (array $a) => ['name' => trim($a['learner']->first_name.' '.$a['learner']->last_name), 'title' => $a['title'], 'why' => $a['why']])->values(),
            'needsSupportCount' => $support->count(),
        ]);
    }

    /** This school year's classes (or another year's), with what the Classes screen's cards show and where each school year stands today. */
    public function classes(Request $request): JsonResponse
    {
        $teacher = $request->user()->teacher;
        $years = app(SchoolYears::class);
        $current = $years->primaryLabel($teacher->id);
        $asked = (string) $request->query('school_year', $current);
        $year = preg_match('/^\d{4}-\d{4}$/', $asked) ? $asked : $current;

        $classes = SchoolClass::where('teacher_id', $teacher->id)->where('school_year', $year)->with('learners')->orderBy('name')->get();
        $byClass = $this->classes->activitiesByClass($teacher->id, $classes);

        // Every school year this teacher has, newest first, with this one always among them (so the picker never loses it).
        $labels = $years->labels($teacher->id)->push($current)->push($year)->unique()->sortDesc()->values();
        $summary = $years->summary($teacher->id, $year);

        return response()->json([
            'schoolYear' => $year,
            'currentSchoolYear' => $current,
            'years' => $labels,
            // The state, the dates and what may still be done in each year; the phone shows these words and never works them out.
            'yearInfo' => $labels->mapWithKeys(fn (string $l) => [$l => $years->summary($teacher->id, $l)]),
            'year' => $summary,
            'readOnly' => ! $summary['can']['manage'],
            'grades' => $teacher->gradesAllowed(),
            'classes' => $classes->map(fn (SchoolClass $c) => TeacherRoster::classCard($c, $byClass))->values(),
            // Classes the teacher archived (any year), newest first, for the Archived list and Restore.
            'archived' => SchoolClass::archivedOf($teacher->id)->map(fn (SchoolClass $c) => [
                'id' => $c->id, 'name' => $c->name, 'grade' => $c->grade_level, 'schoolYear' => $c->school_year,
                'archivedAt' => $c->archived_at?->toIso8601String(),
            ])->values(),
        ]);
    }

    /** Change the first and last day of one of this teacher's school years. */
    public function changeYearDates(Request $request, string $label): JsonResponse
    {
        $teacher = $request->user()->teacher;

        $validated = $request->validate([
            'starts_on' => ['required', 'date_format:Y-m-d'],
            'ends_on' => ['required', 'date_format:Y-m-d'],
        ]);

        return response()->json(['year' => $this->classes->changeYearDates($teacher, $label, $validated['starts_on'], $validated['ends_on'])]);
    }

    /** Would these dates be kept? Asked as the teacher types them, so a slip is said at once and nothing is saved. */
    public function checkYearDates(Request $request): JsonResponse
    {
        $teacher = $request->user()->teacher;
        $keep = $request->query('school_year');

        return response()->json(app(SchoolYears::class)->check($teacher->id, $request->query('starts_on'), $request->query('ends_on'), is_string($keep) && $keep !== '' ? $keep : null));
    }

    /** One class: its learners (with a tag for those who need you), its reading groups and what it has been given. */
    public function showClass(Request $request, SchoolClass $class): JsonResponse
    {
        $teacher = $request->user()->teacher;
        $this->mine($request, $class);

        $class->load('learners.readingSessions');
        $tags = TeacherRoster::tags($teacher);
        $flags = ReadingLevel::levelChecks($class->learners);
        $byClass = $this->classes->activitiesByClass($teacher->id, collect([$class]));
        $general = ClassLevel::general($class);

        return response()->json([
            'class' => TeacherRoster::classCard($class, $byClass),
            // Putting a learner in needs an Active Teacher, a class from this year onward, and a grade the Teacher still handles.
            'canAdd' => $teacher->status === 'Active' && $class->allows('manage') && in_array($class->grade_level, $teacher->gradesAllowed(), true),
            // Archiving the class takes an Active teacher and a school year that is not read-only. `archive` is what it would
            // change, counted by the server so the phone says the same as the website: the learners who leave the class.
            'canArchive' => $teacher->status === 'Active' && $class->allows('archive'),
            'year' => app(SchoolYears::class)->summary($teacher->id, $class->school_year),
            'archive' => $this->classes->archiveImpact($class),
            'generalLevel' => ['label' => $general['label'], 'source' => $general['source']],
            'learners' => $class->learners->sortBy(fn (Learner $l) => mb_strtolower($l->last_name.' '.$l->first_name))->map(fn (Learner $l) => TeacherRoster::learner($l, $tags, $flags))->values(),
            'activities' => collect($byClass[$class->id] ?? [])->map(fn (array $row) => [
                'id' => $row['activity']->id,
                'title' => $row['activity']->title,
                'level' => $row['activity']->difficulty_tier,
                'via' => $row['via'],
                'band' => $row['band'] ? (ReadingLevel::GROUPS[$row['band']]['title'] ?? $row['band']) : null,
                'tag' => $row['tag'],
            ])->values(),
        ]);
    }

    /** A new class (Active Teachers only). The same rules, and the same messages, as the website. */
    public function storeClass(Request $request): JsonResponse
    {
        $teacher = $request->user()->teacher;

        $validated = $request->validate($this->classes->createRules($teacher), $this->classes->createMessages($teacher));
        $class = $this->classes->create($teacher, $validated)->load('learners');

        return response()->json(['class' => TeacherRoster::classCard($class, [])], 201);
    }

    public function updateClass(Request $request, SchoolClass $class): JsonResponse
    {
        $teacher = $request->user()->teacher;
        $this->mine($request, $class, writing: true);

        $validated = $request->validate($this->classes->updateRules($teacher, $class), $this->classes->updateMessages($teacher));
        $this->classes->update($class, $validated);

        return response()->json(['class' => TeacherRoster::classCard($class->load('learners'), $this->classes->activitiesByClass($teacher->id, collect([$class])))]);
    }

    /**
     * Put a learner in this class from a code typed or scanned on the phone. Answers {ok: true, learner} or, with a 422,
     * {ok: false, message} in the website's own words (wrong grade, already in a class, the reading level guard, too many tries).
     */
    public function joinLearner(Request $request, SchoolClass $class): JsonResponse
    {
        $user = $request->user();
        $this->mine($request, $class, writing: true);

        $validated = $request->validate(
            ['learner_code' => ['required', 'string', 'max:30']],
            ['learner_code.required' => 'Type the last 5 characters of the Learner Code.'],
        );

        $result = $this->classes->join($user, $user->teacher, $class, $validated['learner_code']);

        if (! $result['ok']) {
            return response()->json(['ok' => false, 'message' => $result['message']], 422);
        }

        $tags = TeacherRoster::tags($user->teacher);

        return response()->json(['ok' => true, 'learner' => TeacherRoster::learner($result['learner'], $tags)], 201);
    }

    /**
     * Can this code be added to this class? Asked as the code is typed, so the Add button stays off with the reason in words until it can.
     * Never the child's name when the answer is yes; nothing is changed.
     */
    public function checkLearner(Request $request, SchoolClass $class): JsonResponse
    {
        $this->mine($request, $class, writing: true);

        $validated = $request->validate(['learner_code' => ['required', 'string', 'max:30']]);

        $class->loadMissing('learners');

        return response()->json($this->classes->check($request->user()->teacher, $class, $validated['learner_code']));
    }

    /** One learner's page: what the parent shared, where the child reads now, and what suits them (the website's learner window). */
    public function showLearner(Request $request, SchoolClass $class, Learner $learner): JsonResponse
    {
        $teacher = $request->user()->teacher;
        $this->mine($request, $class);
        abort_if($learner->class_id !== $class->id, 404);

        $class->load('learners');

        // Moving a child takes an Active teacher and a school year in progress; the choices are this teacher's other classes of the child's grade.
        $canMove = $teacher->status === 'Active' && $class->allows('manage');

        // The first reading check's record (December 2026 or later); null for a child checked before, or not yet.
        $check = ReadingCheck::latestFor($learner);

        return response()->json([
            'record' => $check ? CheckRecord::forTeacher($check, $learner) : null,
            'learner' => TeacherRoster::learner($learner, TeacherRoster::tags($teacher), ReadingLevel::levelChecks($class->learners)),
            // The class the child is in, so a screen can say "Take Mary out of Sampaguita?".
            'class' => ['id' => $class->id, 'name' => $class->name, 'section' => $class->section],
            'profile' => LearnerProfile::forTeacher($learner),
            'words' => $this->wordsFor($class, $learner),
            'canMove' => $canMove,
            // Taking the child out of this class takes the same: an Active teacher and a school year that still allows changes.
            'canRemove' => $canMove,
            'moveTargets' => $canMove ? $this->classes->moveTargets($teacher, $class, $learner)->map(fn (SchoolClass $c) => ['id' => $c->id, 'name' => $c->name, 'grade' => $c->grade_level, 'section' => $c->section])->values() : [],
        ]);
    }

    /** Take a word off a learner's "My words" list (App\Services\MyWords), or put it back. */
    public function removeWord(Request $request, SchoolClass $class, Learner $learner, PersonalWordBank $entry, MyWords $words): JsonResponse
    {
        $this->guardWord($request, $class, $learner, $entry);
        $words->remove($entry);

        return response()->json(['words' => $this->wordsFor($class, $learner)]);
    }

    public function restoreWord(Request $request, SchoolClass $class, Learner $learner, PersonalWordBank $entry, MyWords $words): JsonResponse
    {
        $this->guardWord($request, $class, $learner, $entry);
        $words->restore($entry);

        return response()->json(['words' => $this->wordsFor($class, $learner)]);
    }

    private function guardWord(Request $request, SchoolClass $class, Learner $learner, PersonalWordBank $entry): void
    {
        $this->mine($request, $class, writing: true);
        abort_if($learner->class_id !== $class->id || $entry->learner_id !== $learner->id, 404);
    }

    /** The learner's words as the website's learner window shows them (it keeps the last 5 removed). */
    private function wordsFor(SchoolClass $class, Learner $learner): array
    {
        $teacher = request()->user()->teacher;

        return app(MyWords::class)->adultList($learner, removedLimit: 5) + [
            'canChange' => $teacher->status === 'Active' && $class->allows('manage'),
            'dotsToLearn' => WordBank::MASTERED_AFTER,
        ];
    }

    /**
     * Take a learner out of this class. The child is NOT deleted: the account, readings and level stay, and the guardians are told (see
     * TeacherClassService::removeLearner, the same rule as the website's "Remove from class").
     */
    public function removeLearner(Request $request, SchoolClass $class, Learner $learner): JsonResponse
    {
        $user = $request->user();
        $this->mine($request, $class, writing: true);

        $this->classes->removeLearner($user, $user->teacher, $class, $learner);

        return response()->json(['message' => "{$learner->first_name} {$learner->last_name} was taken out of \"{$class->name}\". Their account and readings stay with their family, and their parents were told. Add them again any time with their Learner Code."]);
    }

    /**
     * Archive a class. Nothing is deleted: the class is hidden and kept, and its learners are taken out of it (they stay with their
     * families). See TeacherClassService::archive.
     */
    public function archiveClass(Request $request, SchoolClass $class): JsonResponse
    {
        $user = $request->user();
        // Archiving is allowed in a few more states than changing (a year that just ended), so the service decides.
        $this->mine($request, $class);

        $name = $class->name;
        $released = $this->classes->archive($user, $user->teacher, $class);

        return response()->json([
            'message' => $released === 0
                ? "\"{$name}\" is archived."
                : "\"{$name}\" is archived. {$released} ".($released === 1 ? 'learner was' : 'learners were').' taken out of it, and their parents were told.',
            'released' => $released,
        ]);
    }

    /** Bring an archived class back. Its learners are added again with their codes. */
    public function restoreClass(Request $request, int $classId): JsonResponse
    {
        $class = $this->classes->restore($request->user()->teacher, $classId);

        return response()->json(['message' => "\"{$class->name}\" is back. Add its learners again with their codes.", 'class' => ['id' => $class->id, 'name' => $class->name, 'schoolYear' => $class->school_year]]);
    }

    /** Move a learner to another of this teacher's classes of the same year. A refusal comes back as a 422 under `to_class_id`, in the website's words. */
    public function moveLearner(Request $request, SchoolClass $class, Learner $learner): JsonResponse
    {
        $this->mine($request, $class, writing: true);
        $validated = $request->validate(['to_class_id' => ['required', 'integer']], ['to_class_id.required' => 'Choose the class to move to.']);

        $target = $this->classes->move($request->user()->teacher, $class, $learner, (int) $validated['to_class_id']);

        return response()->json(['message' => "{$learner->first_name} {$learner->last_name} moved to \"{$target->name}\".", 'class' => ['id' => $target->id, 'name' => $target->name]]);
    }

    /** The class must be this Teacher's own, and (to change it) in a school year that still lets a teacher change a class. A forged id gets the same 404 as a missing one. */
    private function mine(Request $request, SchoolClass $class, bool $writing = false): void
    {
        abort_if($class->teacher_id !== $request->user()->teacher->id, 404);
        if ($writing) {
            $class->ensureAllows('manage');
        }
    }
}
