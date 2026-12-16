<?php

namespace App\Http\Controllers;

use App\Jobs\GenerateActivitiesJob;
use App\Support\ActivityFit;
use App\Support\GradeMatch;
use App\Support\GenerationBasis;
use App\Models\Activity;
use App\Services\ActivityPhotos;
use App\Models\ActivityAssignment;
use App\Models\ActivityGeneration;
use App\Models\Learner;
use App\Models\OpenRepositoryListing;
use App\Models\SchoolClass;
use App\Services\ActivityAiClient;
use App\Services\ActivitySuggestions;
use App\Services\TeacherActivityService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ActivityController extends Controller
{
    public function __construct(private readonly TeacherActivityService $activities) {}

    /** Drafts shown on the To review tab at a time, and activities per page on My activities. */
    private const TRAY = 4;

    private const PER_PAGE = 20;

    /**
     * The old Generate page: Generate now lives in a window on the Activities screen, so a
     * bookmarked link lands there with the window open.
     */
    public function create(): RedirectResponse
    {
        return redirect()->route('teacher.activities.index', ['generate' => 1]);
    }

    /**
     * Generate Activity — Teacher Actor Prompt Step 7. Deliberately has NO 'teacher.active'
     * middleware: a Pending Teacher can use their 2 free credits, per Step 3. Only "touching real
     * students" actions are gated by Active status.
     *
     * The Teacher chooses how many of EACH level (0 to 5). The request is saved and written in the
     * background (GenerateActivitiesJob), because the real gemini_activity_gen service takes a
     * minute to several minutes and always writes all three levels: too long to hold a web
     * request open. The Activities page follows its progress. Credits are checked BEFORE (Step
     * 7.1) and decremented by exactly 1 only when the activities have been saved (Step 7.6), so a
     * failed or timed-out call never costs a credit.
     */
    public function generate(Request $request): RedirectResponse
    {
        // The rules (credits, levels, the type for the skill, "write it for my class", one request at a time) live in
        // TeacherActivityService, which the phone app calls too.
        $generation = $this->activities->startGeneration($request->user()->teacher, $request->all());

        if ($generation->status === ActivityGeneration::FAILED) {
            $generation->update(['acknowledged_at' => now()]);

            throw ValidationException::withMessages(['generate' => $generation->message]);
        }

        if ($generation->status === ActivityGeneration::DONE) {
            $generation->update(['acknowledged_at' => now()]);

            return redirect()->route('teacher.activities.index', ['view' => 'board'])->with('status', $generation->message);
        }

        $total = $generation->total();

        return redirect()
            ->route('teacher.activities.index', ['view' => 'board'])
            ->with('status', 'The AI is writing your '.$total.' '.Str::plural('activity', $total).'. You can keep working. They appear in To review when they are ready.');
    }

    /**
     * What the Generate window shows under "Write it for": the lines a class's readings say, so the teacher sees
     * the basis before pressing Generate. Read only (no 'teacher.active' guard), and only for the teacher's own class.
     */
    public function basis(Request $request): JsonResponse
    {
        $data = $request->validate([
            'class_id' => ['required', 'integer'],
            'grade_level' => ['required', Rule::in(['Grade 1', 'Grade 2', 'Grade 3'])],
            'activity_type' => ['nullable', 'string', 'max:60'],
        ]);

        try {
            $class = $this->activities->classForGeneration($request->user()->teacher->id, (int) $data['class_id'], $data['grade_level']);
        } catch (ValidationException $e) {
            return response()->json(['ok' => false, 'message' => $e->errors()['class_id'][0]], 422);
        }

        $basis = GenerationBasis::forClass($class, $data['activity_type'] ?? null);

        return response()->json(['ok' => true, 'enough' => $basis['enough'], 'lines' => $basis['lines'], 'facts' => $basis['facts']]);
    }

    /**
     * Where a "Generate activities" request has got to. The Activities page asks every few
     * seconds. If the background worker has not picked the request up (it should within seconds),
     * this page writes it itself, so a request can never sit waiting forever.
     */
    public function generationStatus(Request $request, ActivityGeneration $generation): JsonResponse
    {
        abort_if($generation->teacher_id !== $request->user()->teacher->id, 403);

        if (
            $generation->status === ActivityGeneration::QUEUED
            && $generation->created_at->lt(now()->subSeconds(ActivityGeneration::PICKUP_WAIT_SECONDS))
        ) {
            ignore_user_abort(true);
            GenerateActivitiesJob::dispatchSync($generation->id);
        }

        // A request lost for good (the server restarted while it was writing) is closed here.
        ActivityGeneration::activeFor($generation->teacher_id);

        return response()->json($generation->refresh()->toStatus());
    }

    /** The teacher has seen how a request ended: the notice on Activities can go away. */
    public function dismissGeneration(Request $request, ActivityGeneration $generation): JsonResponse
    {
        abort_if($generation->teacher_id !== $request->user()->teacher->id, 403);

        if (! $generation->isActive()) {
            $generation->update(['acknowledged_at' => now()]);
        }

        return response()->json(['ok' => true]);
    }

    /**
     * Called by the Generate window as it opens, to wake the generator while the teacher is
     * still choosing what to ask for.
     */
    public function warm(ActivityAiClient $activityAi): \Illuminate\Http\Response
    {
        $activityAi->wake();

        return response()->noContent();
    }

    /**
     * Activities — Teacher Actor Prompt Step 8. A review board (new drafts wait in "To review"
     * and are dragged into the level they belong to) and a plain list. `?fragment=1` returns
     * just the board or list, so filtering, paging and dropping a card refresh in place.
     */
    public function index(Request $request): View
    {
        $teacher = $request->user()->teacher;

        $activities = Activity::where('created_by_teacher_id', $teacher->id)
            ->with('assignments', 'repositoryListing.ratings')
            ->orderByDesc('id')
            ->get();

        $data = $this->boardData($request, $activities) + ['teacher' => $teacher];
        $data['state'] = [
            'tab' => $data['tab'],
            'q' => $data['q'],
            'grade' => $data['grade'],
            'status' => $data['status'] ?? 'Approved',
            'tier' => $data['tier'] ?? 'all',
            'skill' => $data['skill'] ?? 'all',
            'unassigned' => ($data['unassigned'] ?? false) ? 1 : '',
            'page' => $data['page'] ?? 0,
            'tray' => $data['tray'] ?? 0,
        ];

        if ($request->boolean('fragment')) {
            return view('teacher.activities._main', $data);
        }

        return view('teacher.activities.index', $data + [
            'competencies' => config('activity_competencies.competencies'),
            'typeLabels' => config('activity_competencies.activity_type_labels'),
            'bands' => config('activity_levels.bands'),
            'shapes' => \App\Support\SkillGrades::shapeMap(),
            'levelInfo' => config('activity_levels.info'),
            'maxPerLevel' => (int) config('activity_levels.max_per_level'),
            'have' => $this->haveCounts($activities),
            'generation' => ActivityGeneration::noticeFor($teacher->id),
            'openGenerate' => $request->boolean('generate') || old('form') === 'generate',
            // The classes a request can be written for: the ones in a running school year, with the grade each one holds.
            'genClasses' => SchoolClass::where('teacher_id', $teacher->id)->orderBy('name')->get()
                ->filter(fn ($c) => $c->allows('assign'))
                ->map(fn ($c) => ['id' => $c->id, 'name' => $c->name, 'grade' => $c->grade_level])
                ->values(),
        ]);
    }

    /**
     * One activity's window: the text, why it is at its level, and every action that applies
     * (approve, edit, reject or restore, move level, assign, share). Fetched when a card opens.
     */
    public function window(Request $request, Activity $activity): View
    {
        $this->authorizeOwnership($request, $activity);
        $teacher = $request->user()->teacher;

        $classes = SchoolClass::where('teacher_id', $teacher->id)->orderBy('name')->get()
            ->filter(fn ($class) => $class->allows('assign'))
            ->values();

        $learners = Learner::whereIn('class_id', $classes->pluck('id'))->with(['schoolClass', 'readingSessions'])->orderBy('first_name')->get();
        $tags = $classes->pluck('group_tag')->filter()->unique()->values();

        // How this activity fits each place it could be given (see ActivityFit): said next to each choice, and
        // checked again on the server when Assign is pressed.
        $fitClass = $classes->mapWithKeys(fn ($c) => [$c->id => GradeMatch::forAudience($activity, $learners->where('class_id', $c->id), $c->name, [$c])]);
        $fitGroup = $tags->mapWithKeys(fn ($tag) => [$tag => GradeMatch::forAudience($activity, $learners->whereIn('class_id', $classes->where('group_tag', $tag)->pluck('id')), 'the '.$tag.' group', $classes->where('group_tag', $tag))]);
        $fitLearner = $learners->mapWithKeys(fn ($l) => [$l->id => GradeMatch::forLearner($activity, $l)]);

        return view('teacher.activities._window', [
            'activity' => $activity->load('assignments.learner', 'assignments.schoolClass', 'repositoryListing.ratings'),
            'teacher' => $teacher,
            'locked' => $teacher->status !== 'Active',
            'assignClasses' => $classes,
            'assignGroupTags' => $tags,
            'assignLearners' => $learners,
            'fitClass' => $fitClass,
            'fitGroup' => $fitGroup,
            'fitLearner' => $fitLearner,
            'levelInfo' => config('activity_levels.info'),
        ]);
    }

    /**
     * Approve a Draft at the level it already has (the AI's suggestion, or the Teacher's pick).
     */
    public function approve(Request $request, Activity $activity): RedirectResponse|JsonResponse
    {
        $this->authorizeOwnership($request, $activity);
        abort_if($activity->status !== 'Draft', 403, 'Only a Draft can be approved.');

        $validated = $request->validate(['level' => ['nullable', Rule::in(config('activity_levels.tiers'))]]);

        return $this->respond($request, $this->activities->approve($activity, $validated['level'] ?? null));
    }

    /**
     * Drag and drop on the board (or the "Move to" menu): put an activity in a level, or reject
     * it. A Draft dropped in a level is approved there; an Approved one is re-leveled; only a
     * Draft can be rejected. The level the AI suggested is never overwritten, so a move is
     * always visible (and is told to the AI the next time the Teacher generates).
     */
    public function place(Request $request, Activity $activity): RedirectResponse|JsonResponse
    {
        $this->authorizeOwnership($request, $activity);

        $validated = $request->validate([
            'level' => ['required', Rule::in([...config('activity_levels.tiers'), 'reject'])],
        ]);

        $done = $this->activities->place($activity, $validated['level']);

        return $this->respond($request, $done['message'], $done['undo'] ? [
            'undo' => ['url' => route('teacher.activities.restore', $activity), 'label' => 'Undo'],
        ] : []);
    }

    /**
     * Edit a Draft's content, then approve in the SAME action — per Step 8: "Saving moves status
     * to Approved in the same action." The level is the one currently chosen.
     */
    public function update(Request $request, Activity $activity): RedirectResponse
    {
        $this->authorizeOwnership($request, $activity);
        abort_if($activity->status !== 'Draft', 403, 'Only a Draft can be edited.');

        $validated = $request->validate($this->activities->editRules());

        return back()->with('status', $this->activities->edit($activity, $validated));
    }

    /** Change or remove the picture of a story, or turn the pictures after single words on or off. The window opens again. */
    public function picture(Request $request, Activity $activity): RedirectResponse
    {
        $this->authorizeOwnership($request, $activity);

        $message = $this->activities->setPicture($activity, $request->validate($this->activities->pictureRules()));

        return back()->with('status', $message)->with('open_window', route('teacher.activities.window', $activity));
    }

    /** The teacher's own photo or drawing on a story (App\Services\ActivityPhotos). The page sends a small copy. */
    public function photo(Request $request, Activity $activity, ActivityPhotos $photos): RedirectResponse
    {
        $this->authorizeOwnership($request, $activity);
        $request->validate($photos->rules(), $photos->messages());

        $message = $photos->save($request->user(), $activity, $request->file('photo'), 'web');

        return back()->with('status', $message)->with('open_window', route('teacher.activities.window', $activity));
    }

    /**
     * Reject a Draft — Step 8's third Draft action.
     */
    public function reject(Request $request, Activity $activity): RedirectResponse|JsonResponse
    {
        $this->authorizeOwnership($request, $activity);

        return $this->respond($request, $this->activities->reject($activity), [
            'undo' => ['url' => route('teacher.activities.restore', $activity), 'label' => 'Undo'],
        ]);
    }

    /**
     * Bring a rejected activity back to "To review" (also what Undo does after a reject).
     */
    public function restore(Request $request, Activity $activity): RedirectResponse|JsonResponse
    {
        $this->authorizeOwnership($request, $activity);

        return $this->respond($request, $this->activities->restore($activity));
    }

    /**
     * Assign — Teacher Actor Prompt Step 8: choose exactly ONE of a specific Learner, a whole
     * Class, or a Group (group_tag shared across this Teacher's classes). Only an Approved
     * Activity can be assigned; every target ID is re-verified as belonging to this Teacher
     * server-side, never trusted just because the form only listed their own options.
     * (A Class Management window can also assign to its own class; see ClassController.)
     */
    public function assign(Request $request, Activity $activity): RedirectResponse
    {
        $this->authorizeOwnership($request, $activity);
        abort_if($activity->status !== 'Approved', 403, 'Only an Approved activity can be assigned.');

        $validated = $request->validate([
            'assign_learner_id' => ['nullable', 'integer'],
            'assign_class_id' => ['nullable', 'integer'],
            'assign_group_tag' => ['nullable', 'string'],
        ]);

        $message = $this->activities->assign(
            $request->user()->teacher,
            $activity,
            isset($validated['assign_learner_id']) ? (int) $validated['assign_learner_id'] : null,
            isset($validated['assign_class_id']) ? (int) $validated['assign_class_id'] : null,
            $validated['assign_group_tag'] ?? null,
        );

        return back()->with('status', $message);
    }

    /**
     * Share to Repository — Teacher Actor Prompt Step 8: the second required action on an
     * Approved card, alongside Assign. Free or Paid (with a price if Paid); on success credits
     * +2 and can only ever happen once per Activity.
     */
    public function shareToRepository(Request $request, Activity $activity): RedirectResponse
    {
        $this->authorizeOwnership($request, $activity);
        abort_if($activity->status !== 'Approved', 403, 'Only an Approved activity can be shared.');
        abort_if($activity->shared_to_repository, 403, 'This activity has already been shared.');

        $validated = $request->validate($this->activities->shareRules());

        return back()->with('status', $this->activities->share($request->user()->teacher, $activity, $validated));
    }

    private function authorizeOwnership(Request $request, Activity $activity): void
    {
        abort_if($activity->created_by_teacher_id !== $request->user()->teacher->id, 403);
    }

    /** A background call (drag and drop) gets JSON; a plain form gets a redirect with a flash. */
    private function respond(Request $request, string $message, array $extra = []): RedirectResponse|JsonResponse
    {
        if ($request->expectsJson()) {
            return response()->json(['message' => $message] + $extra);
        }

        return back()->with('status', $message);
    }

    /**
     * Everything the Activities page needs, worked out from the request's filters. Two tabs:
     * To review (drafts, placed in a level one by one) and My activities (everything approved,
     * with suggestions on top, filters and paging). Old links (view=board, view=list) still land
     * on the right tab.
     *
     * @return array<string, mixed>
     */
    private function boardData(Request $request, Collection $activities): array
    {
        $teacher = $request->user()->teacher;
        $counts = $activities->countBy('status');
        $tiers = config('activity_levels.tiers');

        $tab = $request->query('tab');
        if (! in_array($tab, ['review', 'mine'], true)) {
            $tab = match ($request->query('view')) {
                'list' => 'mine',
                'board' => 'review',
                default => $counts->get('Draft', 0) > 0 ? 'review' : 'mine',
            };
        }

        $query = trim((string) $request->query('q', ''));
        $grade = in_array($request->query('grade'), ['Grade 1', 'Grade 2', 'Grade 3'], true) ? $request->query('grade') : 'All';

        $matches = function (Activity $a) use ($query, $grade) {
            if ($grade !== 'All' && $a->grade_level !== $grade) {
                return false;
            }

            return $query === '' || Str::contains(
                Str::lower($a->title.' '.$a->grade_level.' '.$a->competency_label.' '.$a->typeLabel().' '.$a->topic),
                Str::lower($query),
            );
        };

        $data = [
            'tab' => $tab,
            'q' => $query,
            'grade' => $grade,
            'counts' => ['Draft' => $counts->get('Draft', 0), 'Approved' => $counts->get('Approved', 0), 'Rejected' => $counts->get('Rejected', 0)],
            'locked' => $teacher->status !== 'Active',
            'tiers' => $tiers,
            'levelInfo' => config('activity_levels.info'),
        ];

        if ($tab === 'review') {
            $drafts = $activities->where('status', 'Draft')->filter($matches)->values();
            $pages = max(1, (int) ceil($drafts->count() / self::TRAY));
            $tray = min(max((int) $request->query('tray', 0), 0), $pages - 1);

            return $data + [
                'drafts' => $drafts->slice($tray * self::TRAY, self::TRAY)->values(),
                'draftTotal' => $drafts->count(),
                'tray' => $tray,
                'trayPages' => $pages,
                'trayFrom' => $drafts->isEmpty() ? 0 : $tray * self::TRAY + 1,
            ];
        }

        $status = $request->query('status') === 'Rejected' ? 'Rejected' : 'Approved';
        $tier = in_array($request->query('tier'), $tiers, true) ? $request->query('tier') : 'all';
        $skills = config('activity_competencies.competencies');
        $skill = array_key_exists((string) $request->query('skill'), $skills) ? $request->query('skill') : 'all';
        $unassigned = $request->boolean('unassigned');

        $rows = $activities->where('status', $status)
            ->when($tier !== 'all', fn ($c) => $c->where('difficulty_tier', $tier))
            ->when($skill !== 'all', fn ($c) => $c->where('competency', $skill))
            ->when($unassigned, fn ($c) => $c->filter(fn (Activity $a) => $a->assignments->isEmpty()))
            ->filter($matches)
            ->values();

        $pages = max(1, (int) ceil($rows->count() / self::PER_PAGE));
        $page = min(max((int) $request->query('page', 0), 0), $pages - 1);

        $filtering = $query !== '' || $grade !== 'All' || $tier !== 'all' || $skill !== 'all' || $unassigned;

        return $data + [
            'status' => $status,
            'tier' => $tier,
            'skill' => $skill,
            'skills' => collect($skills)->map(fn ($c) => $c['label'])->all(),
            'unassigned' => $unassigned,
            'filtering' => $filtering,
            'rows' => $rows->slice($page * self::PER_PAGE, self::PER_PAGE)->values(),
            'rowTotal' => $rows->count(),
            'page' => $page,
            'pages' => $pages,
            'perPage' => self::PER_PAGE,
            // Suggestions go first, where nobody has to scroll a long list to find something to
            // assign. They never appear on the Rejected view or once the teacher is searching.
            'weekly' => ($status === 'Approved' && ! $filtering && ! $data['locked']) ? app(ActivitySuggestions::class)->weekly($teacher) : collect(),
        ];
    }

    /**
     * How many activities the Teacher already has for each grade, activity type and level, so
     * the Generate window can say "you already have 6 Hard" next to the counter.
     *
     * @return array<int, array<string, array<string, array{0:int,1:int}>>> [grade][type][tier] => [approved, drafts]
     */
    private function haveCounts(Collection $activities): array
    {
        $have = [];

        foreach ($activities as $a) {
            if (! in_array($a->status, ['Approved', 'Draft'], true)) {
                continue;
            }

            $slot = &$have[$a->gradeNumber()][$a->activity_type][$a->difficulty_tier];
            $slot ??= [0, 0];
            $slot[$a->status === 'Approved' ? 0 : 1]++;
            unset($slot);
        }

        return $have;
    }
}
