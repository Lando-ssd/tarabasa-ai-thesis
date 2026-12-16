<?php

namespace App\Support;

use App\Models\SchoolClass;
use App\Models\TeacherSchoolYear;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * School years that follow the dates a teacher typed (approved by the owner on 2026-12-07), instead of a fixed 1 June.
 *
 * A school year is a label ("2026-2027") plus two dates the teacher types when they open a class. From today's date
 * (Asia/Manila, LearnerClock) the year is in one of five states, and the state says what a teacher may still do:
 *
 *   upcoming  before the first day
 *   running   the first day until the move-up window opens
 *   moveup    the last `move_up_days` days (including the last day)
 *   ended     after the last day, for `grace_days` more days
 *   locked    after that: records can be read, nothing can be changed
 *
 * The numbers are in config/school_year.php. A year with no typed dates (a class made before this existed) is estimated as
 * 1 June to 31 May and says so, until the teacher types the dates. The website and the phone API both read this class, so
 * they cannot disagree. It remembers a teacher's years for the request (SchoolYears is scoped to one) and forgets them when
 * a year or a class changes.
 */
class SchoolYears
{
    public const UPCOMING = 'upcoming';

    public const RUNNING = 'running';

    public const MOVE_UP = 'moveup';

    public const ENDED = 'ended';

    public const LOCKED = 'locked';

    public const STATES = [self::UPCOMING, self::RUNNING, self::MOVE_UP, self::ENDED, self::LOCKED];

    /** @var array<int, Collection<string, array>> typed years by teacher, then label */
    private array $typed = [];

    /** @var array<int, Collection<int, string>> every label a teacher has (typed, or used by a class) */
    private array $labelCache = [];

    public static function make(): self
    {
        return app(self::class);
    }

    public function forget(): void
    {
        $this->typed = [];
        $this->labelCache = [];
    }

    // ---------------------------------------------------------------------------------------------------- the clock and the states

    /** Today in the learners' timezone, as a day (no time). */
    public static function today(): CarbonImmutable
    {
        return self::day(LearnerClock::now()->toDateString());
    }

    public static function day(string $ymd): CarbonImmutable
    {
        return CarbonImmutable::parse($ymd, LearnerClock::timezone())->startOfDay();
    }

    public static function moveUpOpens(CarbonImmutable $end): CarbonImmutable
    {
        return $end->subDays(max(0, (int) config('school_year.move_up_days') - 1));
    }

    /** The first day a year is read-only. */
    public static function readOnlyFrom(CarbonImmutable $end): CarbonImmutable
    {
        return $end->addDays((int) config('school_year.grace_days') + 1);
    }

    public static function stateOf(CarbonImmutable $start, CarbonImmutable $end, ?CarbonImmutable $today = null): string
    {
        $today ??= self::today();

        return match (true) {
            $today->lt($start) => self::UPCOMING,
            $today->lt(self::moveUpOpens($end)) => self::RUNNING,
            $today->lte($end) => self::MOVE_UP,
            $today->lt(self::readOnlyFrom($end)) => self::ENDED,
            default => self::LOCKED,
        };
    }

    /** May a teacher do this (an action in config/school_year.php) in a year that is in this state? */
    public static function allows(string $action, string $state): bool
    {
        return in_array($state, (array) config("school_year.actions.{$action}", []), true);
    }

    // ---------------------------------------------------------------------------------------------------- a teacher's years

    /** The year a teacher typed for this label, or null when it is only estimated (or does not exist). @return array{label: string, start: CarbonImmutable, end: CarbonImmutable, estimated: bool}|null */
    public function typed(int $teacherId, string $label): ?array
    {
        return $this->typedYears($teacherId)->get($label);
    }

    /** @return Collection<string, array{label: string, start: CarbonImmutable, end: CarbonImmutable, estimated: bool}> */
    private function typedYears(int $teacherId): Collection
    {
        return $this->typed[$teacherId] ??= TeacherSchoolYear::where('teacher_id', $teacherId)->get()
            ->mapWithKeys(fn (TeacherSchoolYear $y) => [$y->label => [
                'label' => $y->label,
                'start' => self::day($y->starts_on->toDateString()),
                'end' => self::day($y->ends_on->toDateString()),
                'estimated' => false,
            ]]);
    }

    /** A year with no typed dates: 1 June to 31 May of its label's years, and says so. */
    private function estimated(string $label): array
    {
        $startYear = preg_match('/^(\d{4})/', $label, $m) ? (int) $m[1] : (int) LearnerClock::now()->year;
        [$sm, $sd] = config('school_year.estimated_start');
        [$em, $ed] = config('school_year.estimated_end');

        return [
            'label' => $label,
            'start' => self::day(sprintf('%04d-%02d-%02d', $startYear, $sm, $sd)),
            'end' => self::day(sprintf('%04d-%02d-%02d', $startYear + 1, $em, $ed)),
            'estimated' => true,
        ];
    }

    /** @return array{label: string, start: CarbonImmutable, end: CarbonImmutable, estimated: bool} */
    public function year(int $teacherId, string $label): array
    {
        return $this->typedYears($teacherId)->get($label) ?? $this->estimated($label);
    }

    public function state(int $teacherId, string $label): string
    {
        $y = $this->year($teacherId, $label);

        return self::stateOf($y['start'], $y['end']);
    }

    /** Every school year a teacher has: the ones they typed and the ones their classes belong to, newest first. @return Collection<int, string> */
    public function labels(int $teacherId): Collection
    {
        return $this->labelCache[$teacherId] ??= SchoolClass::where('teacher_id', $teacherId)->distinct()->pluck('school_year')
            ->merge($this->typedYears($teacherId)->keys())
            ->unique()->sortDesc()->values();
    }

    /** The labels whose state lets a teacher do this. @return array<int, string> */
    public function labelsAllowing(int $teacherId, string $action): array
    {
        return $this->labels($teacherId)->filter(fn (string $l) => self::allows($action, $this->state($teacherId, $l)))->values()->all();
    }

    /**
     * The year a teacher is working in now: the one in session or moving up. Between years: the next one to open, or the one that
     * just ended. This is what the dashboard, alerts and analytics count, in place of the old fixed 1 June.
     *
     * @return array<int, string>
     */
    public function currentLabels(int $teacherId): array
    {
        $by = $this->labels($teacherId)->groupBy(fn (string $l) => $this->state($teacherId, $l));

        $live = $by->get(self::RUNNING, collect())->merge($by->get(self::MOVE_UP, collect()));
        if ($live->isNotEmpty()) {
            return $live->values()->all();
        }
        if ($by->has(self::UPCOMING)) {
            return [$by->get(self::UPCOMING)->sortBy(fn (string $l) => $this->year($teacherId, $l)['start']->timestamp)->first()];
        }
        if ($by->has(self::ENDED)) {
            return [$by->get(self::ENDED)->sortByDesc(fn (string $l) => $this->year($teacherId, $l)['end']->timestamp)->first()];
        }

        return [];
    }

    /** The one label a screen calls "this school year": the first current one, else the label the old June rule gives (a teacher with no years yet). */
    public function primaryLabel(int $teacherId): string
    {
        return $this->currentLabels($teacherId)[0] ?? SchoolClass::currentSchoolYear();
    }

    /** Years that count toward a plan's class limit: in session, moving up, or set up ahead (as "this year onward" always did). @return array<int, string> */
    public function openLabels(int $teacherId): array
    {
        return $this->labels($teacherId)->filter(fn (string $l) => in_array($this->state($teacherId, $l), [self::UPCOMING, self::RUNNING, self::MOVE_UP], true))->values()->all();
    }

    // ---------------------------------------------------------------------------------------------------- typing and checking dates

    public static function label(CarbonImmutable $start, CarbonImmutable $end): string
    {
        return $start->year.'-'.$end->year;
    }

    private static function parse(?string $ymd): ?CarbonImmutable
    {
        if ($ymd === null || ! preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', trim($ymd), $m) || ! checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            return null;
        }

        return self::day(trim($ymd));
    }

    public static function show(CarbonImmutable $day): string
    {
        return $day->format('M j, Y');
    }

    /**
     * Are these two dates a school year the teacher can keep? `$keepLabel` is given when changing the dates of a year that already
     * exists (its label cannot change). A year that is only a little short or long is accepted with a warning, because DepEd's years
     * differ and the teacher knows theirs.
     *
     * @return array{ok: bool, message: ?string, warn: ?string, label: ?string}
     */
    public function check(int $teacherId, ?string $startsOn, ?string $endsOn, ?string $keepLabel = null): array
    {
        $bad = fn (string $message, ?string $label = null) => ['ok' => false, 'message' => $message, 'warn' => null, 'label' => $label];

        $start = self::parse($startsOn);
        $end = self::parse($endsOn);

        if (! $start || ! $end) {
            return $bad('Type both dates.');
        }
        if ($end->lte($start)) {
            return $bad('The last day must come after the first day.');
        }

        $label = self::label($start, $end);

        if ($end->year !== $start->year + 1) {
            return $bad("A school year ends the year after it starts, like 2026-2027.", $label);
        }
        if ($keepLabel !== null && $label !== $keepLabel) {
            return $bad("These dates make SY {$label}. This school year is {$keepLabel}.", $label);
        }

        foreach ($this->typedYears($teacherId) as $other) {
            if ($other['label'] !== $label && $start->lte($other['end']) && $end->gte($other['start'])) {
                return $bad("Overlaps SY {$other['label']} ({$other['start']->format('M j, Y')} to {$other['end']->format('M j, Y')}).", $label);
            }
        }

        $days = (int) $start->diffInDays($end);
        [$short, $long] = config('school_year.usual_days');
        $warn = ($days < $short || $days > $long)
            ? "{$days} days is ".($days < $short ? 'short' : 'long').' for a school year. Check the dates.'
            : null;

        // The app's own estimate (what Edit dates opens with) is longer than usual on purpose: say it is an estimate, not a slip.
        if ([$start->month, $start->day] === config('school_year.estimated_start') && [$end->month, $end->day] === config('school_year.estimated_end')) {
            $warn = "These are estimated dates. Type your school's first and last day if you know them.";
        }

        return ['ok' => true, 'message' => null, 'warn' => $warn, 'label' => $label];
    }

    /**
     * Keep the dates a teacher typed (a new year, or new dates for one they have). A refusal is a ValidationException on `ends_on`,
     * so a form shows it next to the field. A teacher can change a year until it is read-only.
     */
    public function save(int $teacherId, string $startsOn, string $endsOn, ?string $keepLabel = null): TeacherSchoolYear
    {
        $check = $this->check($teacherId, $startsOn, $endsOn, $keepLabel);

        if (! $check['ok']) {
            throw ValidationException::withMessages(['ends_on' => $check['message']]);
        }

        if ($keepLabel !== null && ! self::allows('edit_dates', $this->state($teacherId, $keepLabel))) {
            throw ValidationException::withMessages(['ends_on' => 'A finished school year cannot be changed.']);
        }

        return TeacherSchoolYear::updateOrCreate(
            ['teacher_id' => $teacherId, 'label' => $check['label']],
            ['starts_on' => $startsOn, 'ends_on' => $endsOn],
        );
    }

    // ---------------------------------------------------------------------------------------------------- what a screen shows

    /**
     * Everything a screen says about one year: the state, its dates, and how long until it changes. Both the website and the phone
     * API send this, so the two say the same words.
     *
     * @return array{label: string, state: string, name: string, estimated: bool, starts_on: string, ends_on: string, key_dates: array<string, string>, days_left: ?int, can: array<string, bool>}
     */
    public function summary(int $teacherId, string $label): array
    {
        $y = $this->year($teacherId, $label);
        $state = self::stateOf($y['start'], $y['end']);
        $today = self::today();

        $daysLeft = match ($state) {
            self::UPCOMING => (int) $today->diffInDays($y['start']),
            self::RUNNING, self::MOVE_UP => (int) $today->diffInDays($y['end']) + 1,
            self::ENDED => (int) $today->diffInDays(self::readOnlyFrom($y['end'])),
            default => null,
        };

        return [
            'label' => $label,
            'state' => $state,
            'name' => (string) config("school_year.state_names.{$state}"),
            'estimated' => $y['estimated'],
            'starts_on' => $y['start']->toDateString(),
            'ends_on' => $y['end']->toDateString(),
            'key_dates' => [
                'Opens' => self::show($y['start']),
                'Move-up opens' => self::show(self::moveUpOpens($y['end'])),
                'Last day' => self::show($y['end']),
                'Read-only from' => self::show(self::readOnlyFrom($y['end'])),
            ],
            'days_left' => $daysLeft,
            'can' => collect(array_keys(config('school_year.actions')))->mapWithKeys(fn (string $a) => [$a => self::allows($a, $state)])->all(),
        ];
    }
}
