<?php

namespace App\Services;

use App\Models\Activity;
use App\Models\ActivityAssignment;
use App\Models\Learner;
use App\Models\ReadingCheck;
use App\Models\OpenRepositoryListing;
use App\Models\ReadingSession;
use App\Models\SchoolClass;
use App\Models\Teacher;
use App\Models\TeacherSchoolYear;
use App\Models\User;
use App\Support\ClassLevel;
use App\Support\DiagnosticPlacement;
use App\Support\PhilIri;
use App\Support\PinRules;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Random\Engine\Mt19937;
use Random\Randomizer;
use RuntimeException;

/**
 * Loads (and removes) the made-up accounts, classes, children and sample readings described in config/test_data.php, so a
 * rehearsal or a demo does not start with empty screens. Accounts and children are made through the same services a real sign up
 * uses; the readings are invented. The first set is loaded in one transaction and only once. The larger set (config "more") is
 * added on top, one teacher at a time, and only for teachers who are not there yet. Removing deletes only accounts whose email
 * starts with the test prefix.
 */
class TestDataService
{
    public const PASSWORD_MIN = 12;

    public function loaded(): bool
    {
        return $this->testUsers()->exists();
    }

    /** Why this password and PIN cannot be used, or null when they can. */
    public function refusal(?string $password, ?string $pin): ?string
    {
        if (strlen((string) $password) < self::PASSWORD_MIN) {
            return 'Set TEST_DATA_PASSWORD to at least '.self::PASSWORD_MIN.' characters.';
        }

        if ($why = PinRules::refusal((string) $pin)) {
            return 'Set TEST_DATA_PIN to 4 numbers. '.$why;
        }

        return null;
    }

    public function email(string $first, string $last): string
    {
        return config('test_data.email_prefix').strtolower(str_replace(' ', '', "{$first}.{$last}")).'@'.config('test_data.email_domain');
    }

    /** @return bool false when everything is already there (nothing is changed) */
    public function load(string $password, string $pin): bool
    {
        if ($why = $this->refusal($password, $pin)) {
            throw new RuntimeException($why);
        }

        $first = ! $this->loaded();

        if ($first) {
            $this->loadFirstSet($password, $pin);
        }

        return $this->addMore($password, $pin) > 0 || $first;
    }

    private function loadFirstSet(string $password, string $pin): void
    {
        DB::transaction(function () use ($password, $pin) {
            $teachers = $this->makeTeachers($password);
            $classes = $this->makeClasses($teachers);
            $parents = $this->makeParents($password);
            $activities = [];

            foreach (config('test_data.children') as $i => [$first, $family, $grade, $classKey, $rung, $readings]) {
                $learner = $this->makeChild($parents[$family], $first, $family, $grade, $rung, $pin);
                $class = $classKey ? $classes[$classKey] : null;
                // A child with no class yet still needs someone's activity for the sample reading check.
                $teacher = $class ? $class->teacher : $teachers['rosario'];

                if ($rung !== null) {
                    $set = $activities["{$teacher->id}|{$grade}|{$rung}"] ??= $this->makeActivities($teacher, $grade, $rung);
                    $this->recordReadings($learner, $rung, $set, $readings, $i);
                }

                if ($class) {
                    $this->enroll($class, $learner, $set ?? []);
                }

                app(BadgeService::class)->sync($learner->fresh());
                unset($set);
            }

            foreach ($classes as $class) {
                $this->assignToClass($class, $activities);
            }

            $this->share($teachers, config('test_data.shared'), $activities);
        });
    }

    /**
     * The larger set, worked out from the lists in config/test_data.php. The same lists always give the same people.
     *
     * @return array<string, array{first:string, last:string, status:string, grades:list<string>, classes:list<array>}>
     */
    public function morePlan(): array
    {
        $more = config('test_data.more');
        if (! $more) {
            return [];
        }

        $total = $more['children_per_class'] * array_sum(array_map(fn (array $t) => count($t[3]), $more['teachers']));

        // Guardians have one, two or three children. Their places are mixed, so brothers and sisters are not all in one class.
        $places = [];
        for ($g = 0; count($places) < $total; $g++) {
            $guardian = [$more['guardian_names'][$g % count($more['guardian_names'])], $more['family_names'][$g % count($more['family_names'])]];
            $size = min([1, 2, 1, 1, 3, 1][$g % 6], $total - count($places));
            array_push($places, ...array_fill(0, $size, $guardian));
        }
        $places = (new Randomizer(new Mt19937(2026)))->shuffleArray($places);

        $plan = [];
        $taken = [];
        $child = 0;
        $classNumber = 0;
        $names = $more['child_names'];

        foreach ($more['teachers'] as $key => $row) {
            [$first, $last, $status, $classes] = $row;
            $plan[$key] = [
                'first' => $first, 'last' => $last, 'status' => $status,
                'grades' => $row[4] ?? array_values(array_unique(array_column($classes, 1))), 'classes' => [],
            ];

            foreach ($classes as [$section, $grade, $kind]) {
                $steps = [];
                for ($n = 0; $n < $more['children_per_class']; $n++) {
                    $steps[] = $kind === 'starters' ? ($n % 4 === 3 ? 1 : 0) : $more['steps'][$grade][$n % count($more['steps'][$grade])];
                }
                rsort($steps); // Independent readers join first: they set the general level of the class (ClassLevel).
                $children = [];

                foreach ($steps as $n => $rung) {
                    [$guardian, $family] = $places[$child];
                    $try = $child * 7;
                    while (isset($taken[$names[$try % count($names)].' '.$family])) {
                        $try++;
                    }
                    $name = $names[$try % count($names)];
                    $taken["{$name} {$family}"] = true;
                    $readings = $more['readings'][$kind];
                    $children[] = [
                        'first' => $name, 'family' => $family, 'guardian' => $guardian, 'rung' => $rung,
                        'readings' => $readings[($n + $classNumber) % count($readings)], 'seed' => 40 + $child,
                    ];
                    $child++;
                }

                $plan[$key]['classes'][] = ['section' => $section, 'grade' => $grade, 'children' => $children];
                $classNumber++;
            }
        }

        return $plan;
    }

    /** @return array the teachers of the larger set who are not there yet */
    public function missingMore(): array
    {
        $plan = $this->morePlan();
        $there = User::whereIn('email', array_values(array_map(fn (array $t) => $this->email($t['first'], $t['last']), $plan)))->pluck('email')->all();

        return array_filter($plan, fn (array $t) => ! in_array($this->email($t['first'], $t['last']), $there, true));
    }

    /**
     * Adds every teacher of the larger set who is not there yet, each with their classes, children and guardians. One teacher is
     * one transaction: a start that is cut short leaves whole teachers only, and the next start adds the rest.
     *
     * @return int teachers added
     */
    private function addMore(string $password, string $pin): int
    {
        $missing = $this->missingMore();
        if ($missing === []) {
            return 0;
        }

        // Hashing a password is slow on purpose and the free server is small, so hundreds of them would keep it busy for many
        // minutes. The shared password and PIN are hashed once, at full strength, and put on every new account.
        $strength = (int) config('hashing.bcrypt.rounds', 12);
        $hashes = ['password' => Hash::make($password), 'pin' => Hash::make($pin)];
        Hash::setRounds(4);

        try {
            foreach ($missing as $key => $plan) {
                DB::transaction(fn () => $this->addTeacher($key, $plan, $password, $pin, $hashes));
            }
        } finally {
            Hash::setRounds($strength);
        }

        return count($missing);
    }

    private function addTeacher(string $key, array $plan, string $password, string $pin, array $hashes): void
    {
        $teacher = $this->makeTeacher($key, $plan['first'], $plan['last'], $plan['grades'], $plan['status'], $password);
        $users = [$teacher->user_id];
        $learners = [];
        $activities = [];

        foreach ($plan['classes'] as $row) {
            $class = $this->makeClass($teacher, $row['section'], $row['grade']);

            foreach ($row['children'] as $child) {
                $guardian = User::where('email', $this->email($child['guardian'], $child['family']))->first();
                if ($guardian === null) {
                    $guardian = $this->makeParent($child['guardian'], $child['family'], $password);
                    $users[] = $guardian->id;
                }

                $learner = $this->makeChild($guardian, $child['first'], $child['family'], $row['grade'], $child['rung'], $pin);
                $set = $activities["{$teacher->id}|{$row['grade']}|{$child['rung']}"] ??= $this->makeActivities($teacher, $row['grade'], $child['rung']);
                $this->recordReadings($learner, $child['rung'], $set, $child['readings'], $child['seed']);
                $this->enroll($class, $learner, $set);
                app(BadgeService::class)->sync($learner->fresh());
                $learners[] = $learner->id;
            }

            $this->assignToClass($class, $activities);
        }

        $shares = array_values(array_filter(config('test_data.more.shared'), fn (array $s) => $s[0] === $key));
        $this->share([$key => $teacher], $shares, $activities);

        // Straight to the table: the model would treat a ready made hash as a new password.
        User::whereIn('id', $users)->update(['password' => $hashes['password']]);
        Learner::whereIn('id', $learners)->update(['pin' => $hashes['pin']]);
    }

    /** Puts a child in a class by the app's own rules and gives them the first two texts of their step. */
    private function enroll(SchoolClass $class, Learner $learner, array $set): void
    {
        if ($why = ClassLevel::joinRefusal($class->teacher, $class->load('learners.readingSessions'), $learner->fresh())) {
            throw new RuntimeException("Test data breaks a class rule: {$why}");
        }
        $learner->update(['class_id' => $class->id]);

        foreach (array_slice($set, 0, 2) as $activity) {
            $this->assign(['activity_id' => $activity->id, 'learner_id' => $learner->id, 'assigned_by_teacher_id' => $class->teacher_id]);
        }
    }

    /** One activity for the whole class: a text of its lowest step, so nobody in the class finds it too long. */
    private function assignToClass(SchoolClass $class, array $activities): void
    {
        $lowest = (int) $class->learners()->min('reading_rung');
        $set = $activities["{$class->teacher_id}|{$class->grade_level}|{$lowest}"] ?? $this->makeActivities($class->teacher, $class->grade_level, $lowest);
        $this->assign(['activity_id' => $set[2]->id, 'class_id' => $class->id, 'assigned_by_teacher_id' => $class->teacher_id]);
    }

    /**
     * The learning path the recommendation service works out after a first reading check, for test children who have none yet.
     * Asked outside the loading transaction: it is another server and may be asleep. The first failure stops the round, so a
     * sleeping service is not waited for once per child; running the tool again fills in the rest.
     *
     * @return int test children with a check who still have no path
     */
    public function fillPaths(): int
    {
        $waiting = Learner::whereNull('subdomain_states')->whereNotNull('reading_rung')
            ->whereHas('parents.user', fn ($q) => $this->onlyTest($q))->get();

        foreach ($waiting as $i => $learner) {
            $step = DiagnosticPlacement::ladder()[(int) $learner->reading_rung] ?? null;
            $accuracy = (float) ReadingSession::where('learner_id', $learner->id)->where('session_type', 'Diagnostic')->value('accuracy_percent');

            if ($step === null || ! app(AdaptiveLearningService::class)->initializeFromDiagnostic($learner, DiagnosticPlacement::score($step, $accuracy), $step)) {
                return $waiting->count() - $i;
            }
        }

        return 0;
    }

    /** Deletes every test account with the children, classes and activities that belong to it. @return int accounts deleted */
    public function remove(): int
    {
        // Parents first: their children go with them, before the classes those children sit in.
        $users = $this->testUsers()->get()->sortBy(fn (User $u) => $u->user_type === 'Parent' ? 0 : 1)->values();

        // An ordinary deletion keeps a teacher's activities (reading history may point at them). Test activities that nothing
        // points at any more are deleted too, so nothing made up is left behind.
        $activityIds = Activity::whereIn('created_by_teacher_id', Teacher::whereIn('user_id', $users->pluck('id'))->pluck('id'))->pluck('id');

        foreach ($users as $user) {
            app(DataErasureService::class)->eraseTestAccount($user);
        }

        Activity::whereIn('id', $activityIds)
            ->whereNotIn('id', ReadingSession::whereNotNull('activity_id')->select('activity_id'))
            ->delete();

        return $users->count();
    }

    /**
     * The list of accounts as it stands now. The password and PIN are added only when they are passed in (a practice copy); on the
     * live site they are never written anywhere.
     */
    public function sheet(?string $password = null, ?string $pin = null): string
    {
        $lines = ['TaraBasa test accounts. Made-up names, sample reading history. Not real people.', ''];

        if ($password !== null) {
            $lines[] = "Password for every teacher and parent below: {$password}";
        }
        if ($pin !== null) {
            $lines[] = "PIN for every child below: {$pin}";
        }

        $lines[] = '';
        $lines[] = 'TEACHERS';
        foreach (Teacher::with(['user', 'classes.learners'])->whereHas('user', fn ($q) => $this->onlyTest($q))->get() as $teacher) {
            $lines[] = "  {$teacher->user->first_name} {$teacher->user->last_name}  |  {$teacher->user->email}  |  {$teacher->status}";
            foreach ($teacher->classes as $class) {
                $lines[] = "      {$class->grade_level} {$class->name}: {$class->learners->count()} learners";
            }
        }

        $lines[] = '';
        $lines[] = 'PARENTS AND THEIR CHILDREN (a child signs in with the code and the PIN)';
        foreach ($this->testUsers()->where('user_type', 'Parent')->orderBy('id')->get() as $user) {
            $lines[] = "  {$user->first_name} {$user->last_name}  |  {$user->email}";
            foreach ($user->parentProfile->learners()->with('schoolClass')->get() as $learner) {
                $where = $learner->schoolClass?->name ?? 'no class yet';
                $check = $learner->mastery_level === null ? 'no reading check yet' : \App\Support\ReadingLevel::bandLabel(\App\Support\ReadingLevel::band($learner));
                $lines[] = "      {$learner->learner_code}  {$learner->first_name} {$learner->last_name}, {$learner->grade_level}, {$where}, {$check}";
            }
        }

        return implode(PHP_EOL, $lines).PHP_EOL;
    }

    private function testUsers()
    {
        return $this->onlyTest(User::query());
    }

    private function onlyTest($query)
    {
        return $query->where('email', 'like', config('test_data.email_prefix').'%@'.config('test_data.email_domain'));
    }

    /** @return array<string, Teacher> */
    private function makeTeachers(string $password): array
    {
        $made = [];

        foreach (config('test_data.teachers') as $key => [$first, $last, $grades, $status]) {
            $made[$key] = $this->makeTeacher($key, $first, $last, $grades, $status, $password);
        }

        return $made;
    }

    private function makeTeacher(string $key, string $first, string $last, array $grades, string $status, string $password): Teacher
    {
        $user = app(AccountAuthService::class)->registerTeacher([
            'first_name' => $first, 'middle_initial' => null, 'last_name' => $last, 'email' => $this->email($first, $last),
            'password' => $password, 'school_name' => config('test_data.school_name'), 'employee_id' => 'TEST-'.strtoupper($key),
            'contact_number' => null, 'grades_mode' => count($grades) > 1 ? 'multi' : 'single', 'grades_handled' => $grades, 'accepts_terms' => true,
        ]);
        $user->forceFill(['email_verified_at' => now(), 'status' => 'Active'])->save();

        $teacher = $user->teacher;
        $teacher->update(['status' => $status, 'grades_handled' => $grades]);

        // An approved sample teacher counts as checked and has a year of the Plus plan, so the screens can be shown without
        // a payment first (the owner's decision, December 2026). A Pending one stays a teacher who has not sent a license.
        if ($status === 'Active') {
            $teacher->update(['license_status' => 'legacy', 'plan' => 'plus', 'plan_ends_at' => now()->addYear()]);
        }

        return $teacher;
    }

    /** @return array<string, SchoolClass> */
    private function makeClasses(array $teachers): array
    {
        return collect(config('test_data.classes'))->map(fn (array $c) => $this->makeClass($teachers[$c[0]], $c[1], $c[2]))->all();
    }

    private function makeClass(Teacher $teacher, string $section, string $grade): SchoolClass
    {
        // The school year is the dates a teacher typed (App\Support\SchoolYears): made-up dates, one row per teacher, so every class agrees.
        $year = config('test_data.school_year');
        TeacherSchoolYear::firstOrCreate(
            ['teacher_id' => $teacher->id, 'label' => $year['label']],
            ['starts_on' => $year['starts_on'], 'ends_on' => $year['ends_on']],
        );

        return SchoolClass::create([
            'teacher_id' => $teacher->id, 'name' => $section, 'grade_level' => $grade, 'section' => $section,
            'group_tag' => null, 'school_year' => $year['label'],
        ]);
    }

    /** @return array<string, User> family => guardian */
    private function makeParents(string $password): array
    {
        $made = [];
        $guardians = collect(config('test_data.families'))->map(fn (string $first, string $family) => [$first, $family])->all();
        $guardians['second'] = config('test_data.second_guardian');

        foreach ($guardians as $key => [$first, $last]) {
            $made[$key] = $this->makeParent($first, $last, $password);
        }

        return $made;
    }

    private function makeParent(string $first, string $last, string $password): User
    {
        $user = app(AccountAuthService::class)->registerParent([
            'first_name' => $first, 'middle_initial' => null, 'last_name' => $last, 'email' => $this->email($first, $last),
            'password' => $password, 'accepts_terms' => true,
        ]);
        $user->forceFill(['email_verified_at' => now(), 'status' => 'Active'])->save();

        return $user->fresh();
    }

    private function makeChild(User $guardian, string $first, string $family, string $grade, ?int $rung, string $pin): Learner
    {
        // The Parent no longer says how the child reads (December 2026): the level comes only from the reading check below.
        return app(ParentChildService::class)->create($guardian, [
            'first_name' => $first, 'middle_name' => null, 'last_name' => $family, 'grade_level' => $grade,
            'avatar_id' => \App\Http\Controllers\LearnerController::AVATARS[strlen($first.$family) % 8], 'theme_color' => 'blue',
            'pin' => $pin, 'parent_consent' => true,
        ]);
    }

    /** @return list<Activity> the three texts of one step, for one teacher and grade */
    private function makeActivities(Teacher $teacher, string $grade, int $rung): array
    {
        // Step 6 has no texts of its own here, because no test child sits on it.
        [$type, $texts] = config("test_data.texts.{$rung}");
        $competency = match ($type) {
            'sentence_reading' => 'reading_fluency',
            'passage_reading' => 'reading_comprehension',
            default => 'foundational_reading',
        };

        return array_map(fn (array $t) => Activity::create([
            'created_by_teacher_id' => $teacher->id, 'grade_level' => $grade, 'competency' => $competency,
            'competency_label' => config("activity_competencies.competencies.{$competency}.label"), 'activity_type' => $type,
            'difficulty_tier' => $rung === 0 ? 'Easy' : ($rung <= 3 ? 'Medium' : 'Hard'), 'title' => $t[0],
            'instructions' => 'Read the words aloud.', 'passage_text' => $t[1], 'reference_text' => $t[1],
            'word_count' => Activity::countWords($t[1]), 'status' => 'Approved',
        ]), $texts);
    }

    /** Given two weeks ago, before the sample readings, so those readings count toward the assignment. */
    private function assign(array $fields): void
    {
        $assignment = new ActivityAssignment($fields);
        $assignment->assigned_at = now()->subDays(14);
        $assignment->save();
    }

    /** The sample first reading check, then the sample readings of the last two weeks. */
    private function recordReadings(Learner $learner, int $rung, array $set, string $kind, int $seed): void
    {
        $level = ReadingProgression::levelForRung($rung);
        $checkedAt = now()->subDays(15)->setTime(9, $seed % 50);

        $placement = $this->sampleCheck($learner, $rung, $checkedAt, $seed);
        $learner->update([
            'mastery_level' => $level, 'reading_rung' => $rung, 'rung_changed_at' => $checkedAt,
            'reading_band' => $placement['band'], 'reading_band_rung' => $placement['rung'],
        ]);
        $this->reading($learner, $set[0], $kind === 'support' ? 66 : 83, $checkedAt, 'Diagnostic', $seed);

        // [which text (0 = A, 1 = B), accuracy, days ago]
        $plan = match ($kind) {
            'strong' => [[0, 92, 8], [1, 96, 3]],
            'ready' => [[0, 94, 4], [0, 92, 2]],
            'steady' => [[0, 76, 10], [0, 84, 6], [1, 87, 2]],
            'support' => [[0, 55, 7], [1, 48, 4], [0, 60, 1]],
            'weak' => [[0, 86, 9], [0, 78, 5], [1, 64, 1]],
            default => [],
        };

        foreach ($plan as [$which, $accuracy, $daysAgo]) {
            $this->reading($learner, $set[$which], $accuracy, now()->subDays($daysAgo)->setTime(10, ($seed * 3) % 60), 'Practice', $seed);
        }

        $count = count($plan);
        $learner->update(['points' => $count * 15 + ($kind === 'strong' ? 20 : 0), 'streak' => $count > 0 ? 1 + ($seed % 3) : 0]);
    }

    /**
     * A made-up first reading check that places the child on $rung, worked out with the real rules (PhilIri and
     * LearnerDiagnosticService::placement) on the bank's real letters, words, stories and questions, so the teacher's "How
     * the level was worked out" window shows a full record. The check never places a child on rung 3 (it gives 0, 1, 2, 4, 5
     * or 6): such a child is recorded as placed on rung 2 and moved up by practice afterwards.
     *
     * @return array{band: string, rung: int}
     */
    private function sampleCheck(Learner $learner, int $rung, Carbon $when, int $seed): array
    {
        $ids = app(DiagnosticBank::class)->checkIds();
        $pick = fn (array $list) => Activity::find($list[$seed % max(1, count($list))] ?? 0);

        // [letters right of 10, words right of 10 or null when not reached, [story grade => [word reading aimed at, questions right]]]
        [$lettersRight, $wordsRight, $plan] = match (true) {
            $rung === 0 => [4, null, []],
            $rung === 1 => [9, 5, []],
            $rung <= 3 => [10, 9, [1 => [86, 2]]],
            $rung === 4 => [10, 10, [1 => [95, 4], 2 => [88, 2]]],
            $rung === 5 => [10, 10, [1 => [98, 5], 2 => [94, 4], 3 => [87, 2]]],
            default => [10, 10, [1 => [99, 5], 2 => [97, 5], 3 => [95, 4]]],
        };

        $results = [];
        foreach (['letters' => $lettersRight, 'words' => $wordsRight] as $part => $right) {
            if ($right === null || ! ($activity = $pick($ids[$part]))) {
                continue;
            }
            $total = (int) $activity->word_count;
            $percent = round($right / max(1, $total) * 100, 1);
            // The last ones are the missed ones, so the parent's "Why this step" window has something to show.
            $items = [];
            foreach (preg_split('/\s+/', trim((string) $activity->passage_text), -1, PREG_SPLIT_NO_EMPTY) as $i => $word) {
                $items[] = ['text' => $word, 'state' => $i < $right ? 'right' : 'missed', 'heard' => null];
            }
            $results[] = [
                'part' => $part, 'activity_id' => $activity->id, 'title' => $activity->title, 'correct' => $right, 'total' => $total,
                'notSure' => 0, 'percent' => $percent, 'passed' => $percent >= (float) config('diagnostic.check.go_on_at'), 'items' => $items,
            ];
        }

        foreach ($plan as $grade => [$aim, $right]) {
            if (! ($story = $pick($ids['stories'][$grade] ?? []))) {
                continue;
            }
            $words = (int) $story->word_count;
            $miscues = (int) round($words * (100 - $aim) / 100);
            $wordScore = PhilIri::wordScore($words, $miscues);
            $wordBand = PhilIri::wordBand($wordScore);

            $items = [];
            foreach (array_values($story->follow_up_questions ?: []) as $i => $q) {
                $correct = $i < $right;
                $items[] = [
                    'kind' => $q['kind'] ?? 'literal', 'question' => $q['question'] ?? '',
                    'picked' => $correct ? $q['answer'] : collect($q['choices'] ?? [])->first(fn ($c) => $c !== $q['answer']),
                    'answer' => $q['answer'] ?? null, 'correct' => $correct, 'lookedBack' => $i === 1,
                ];
            }
            $comprehension = PhilIri::comprehensionScore($right, count($items));
            $comprehensionBand = $comprehension === null ? null : PhilIri::comprehensionBand($comprehension);
            $seconds = (int) round($words * 60 / (35 + $grade * 10 + $seed % 9));

            // Longer words of the story, spread through it, stand for the ones read differently.
            preg_match_all("/[A-Za-z']{4,}/", (string) $story->passage_text, $long);
            $long = array_values(array_unique(array_map('strtolower', $long[0])));
            $missed = [];
            for ($k = 0; $k < min($miscues, count($long)); $k++) {
                $word = $long[($seed + $k * 3) % count($long)];
                $missed[$word] = ['word' => $word, 'heard' => null];
            }

            $results[] = [
                'part' => 'story', 'grade' => $grade, 'activity_id' => $story->id, 'title' => $story->title,
                'words' => $words, 'counted' => $words, 'notSure' => 0,
                'miscues' => ['substitution' => intdiv($miscues + 1, 2), 'omission' => intdiv($miscues, 2), 'insertion' => 0, 'total' => $miscues],
                'wordScore' => $wordScore, 'wordBand' => $wordBand,
                'questions' => ['correct' => $right, 'total' => count($items), 'items' => $items],
                'comprehension' => $comprehension, 'comprehensionBand' => $comprehensionBand,
                'profile' => PhilIri::profile($wordBand, $comprehensionBand),
                'seconds' => $seconds, 'speed' => PhilIri::speed($words, $seconds),
                'missed' => array_values($missed),
            ];
        }

        $placement = LearnerDiagnosticService::placement((string) $learner->grade_level, $results);
        $parts = array_values(array_filter($results, fn ($r) => $r['part'] !== 'story'));
        $letters = collect($parts)->firstWhere('part', 'letters');
        $words = collect($parts)->firstWhere('part', 'words');

        ReadingCheck::create([
            'learner_id' => $learner->id, 'grade_level' => (string) $learner->grade_level,
            'letters_correct' => $letters['correct'] ?? null, 'letters_total' => $letters['total'] ?? null,
            'words_correct' => $words['correct'] ?? null, 'words_total' => $words['total'] ?? null,
            'parts' => $parts, 'stories' => array_values(array_filter($results, fn ($r) => $r['part'] === 'story')),
            'band' => $placement['band'], 'start_rung' => $placement['rung'], 'channel' => 'web',
            'started_at' => $when->copy()->subMinutes(12), 'finished_at' => $when,
        ]);

        return $placement;
    }

    private function reading(Learner $learner, Activity $activity, float $accuracy, Carbon $when, string $type, int $seed): void
    {
        $words = preg_split('/\s+/', strtolower(preg_replace('/[^A-Za-z\' ]+/', ' ', $activity->reference_text)), -1, PREG_SPLIT_NO_EMPTY);
        $misses = (int) round((100 - $accuracy) / 100 * count($words));
        $missed = [];
        for ($k = 0; count($missed) < $misses && $k < count($words); $k++) {
            $missed[($seed + $k * 3) % count($words)] = true;
        }

        $feedback = [];
        foreach ($words as $n => $word) {
            if (! isset($missed[$n])) {
                $feedback[] = ['reference' => $word, 'spoken' => $word, 'status' => 'correct'];
            } elseif ($n % 3 === 0 || strlen($word) < 3) {
                $feedback[] = ['reference' => $word, 'spoken' => null, 'status' => 'deletion'];
            } else {
                $feedback[] = ['reference' => $word, 'spoken' => substr($word, 0, -1), 'status' => 'substitution'];
            }
        }

        $session = new ReadingSession([
            'learner_id' => $learner->id, 'activity_id' => $activity->id, 'accuracy_percent' => $accuracy,
            'wcpm' => (int) round($accuracy / 2) + ($seed % 7),
            'skipped_word_count' => count(array_filter($feedback, fn ($f) => $f['status'] === 'deletion')),
            'substitution_count' => count(array_filter($feedback, fn ($f) => $f['status'] === 'substitution')),
            'insertion_count' => 0, 'word_feedback' => $feedback,
            'level_before' => $learner->mastery_level, 'level_after' => $learner->mastery_level,
            'rung_before' => $learner->reading_rung, 'rung_after' => $learner->reading_rung,
            'flagged_needs_attention' => $accuracy < 70, 'session_type' => $type,
            'initiated_by' => $type === 'Diagnostic' ? 'Parent' : 'Teacher',
        ]);
        $session->timestamp = $when;
        $session->save();

        if ($type === 'Practice') {
            app(WordBank::class)->record($learner, $session, $feedback);
        }
    }

    private function share(array $teachers, array $listings, array $activities): void
    {
        foreach ($listings as [$key, $grade, $rung, $price]) {
            $teacher = $teachers[$key];
            $set = $activities["{$teacher->id}|{$grade}|{$rung}"] ?? $this->makeActivities($teacher, $grade, $rung);
            $activity = $set[2];

            OpenRepositoryListing::create(['activity_id' => $activity->id, 'teacher_id' => $teacher->id, 'price_type' => $price > 0 ? 'Paid' : 'Free', 'price' => $price]);
            $activity->update(['shared_to_repository' => true]);
        }
    }
}
