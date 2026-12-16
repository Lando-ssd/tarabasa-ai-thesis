<?php

namespace App\Support;

use App\Models\Learner;
use App\Models\ReadingCheck;

/**
 * The teacher's record of how a child's first reading check worked out the level: every number with the formula it came from,
 * like Phil-IRI's rating sheet and summary (Forms 3 and 4, Phil-IRI Manual 2018 p. 7). The website (partials/check-record)
 * and the phone app (the teacher's learner screen) both show these words, so the two cannot disagree. A parent has their own,
 * plainer window (CheckExplanation) and the child sees only their step.
 *
 * The arithmetic is PhilIri's; the lines come from config/diagnostic.php (`check`).
 */
class CheckRecord
{
    private const KINDS = ['literal' => 'Literal', 'inferential' => 'Inferential', 'critical' => 'Critical'];

    /** @return array<string, mixed> */
    public static function forTeacher(ReadingCheck $check, Learner $learner): array
    {
        $name = (string) $learner->first_name;
        $grade = max(1, min(3, (int) preg_replace('/\D/', '', (string) $check->grade_level)));
        $line = config('diagnostic.check');
        $stories = $check->stories ?? [];
        $parts = collect($check->parts ?? [])->keyBy('part');
        $when = $check->finished_at?->timezone('Asia/Manila');
        $rung = (int) $check->start_rung;

        return [
            'band' => (string) $check->band,
            'grade' => (string) $check->grade_level,
            'date' => $when?->format('M j, Y'),
            'summary' => self::summary($check, $name, $grade, collect($stories)->firstWhere('grade', $grade), $parts->has('words')),
            'practice' => [
                'before' => 'Practice starts on ',
                'step' => ReadingLevel::stepNameForRung($rung),
                'after' => self::startReason($rung),
            ],
            'partsTitle' => 'Parts 1 and 2: letters and words (7 of 10 goes on)',
            'parts' => collect(['letters' => 'Letters', 'words' => 'Words'])
                ->map(fn (string $title, string $key) => self::part($title, $parts->get($key), (float) $line['go_on_at']))
                ->values()->all(),
            'storiesTitle' => 'Part 3: stories (Phil-IRI Table 7 and Table 8)',
            'stories' => array_values(array_map(fn (array $s) => self::story($s, $grade), $stories)),
            'note' => 'Word reading = (words − miscues) ÷ words × 100 (Phil-IRI Manual 2018, p. 19). Comprehension = correct ÷ questions × 100 (p. 20). '
                ."Table 7 (p. 21): Independent {$line['word_reading']['independent']}% and up and {$line['comprehension']['independent']}% and up; "
                ."Instructional {$line['word_reading']['instructional']}% and up and {$line['comprehension']['instructional']}% and up; below that, ".ReadingLevel::name('frustration').'. '
                .'Table 8: the lower of the two. A score between two ranges takes the lower one (ours). Self-corrections may be counted as miscues by the speech checker. '
                .'This is not the Phil-IRI test: the stories and questions are the team\'s own and Phil-IRI is made for Grades 3 to 6. '
                .'Checked '.($when?->format('M j, Y g:i A') ?? '').($check->channel === 'phone' ? ', on the phone app' : '').'.',
        ];
    }

    /** What follows the step in "Practice starts on". A child who stopped at the letters or the words never reached a story. */
    private static function startReason(int $rung): string
    {
        $what = ' ('.strtolower(ReadingLevel::RUNG_LABELS[$rung] ?? '').')';
        $low = ReadingLevel::name('frustration');

        return match (true) {
            $rung <= 1 => $what.'.',
            $rung <= 3 => "{$what}, because the Grade 1 story was at the {$low} level.",
            default => "{$what}: the hardest story that was not at the {$low} level.",
        };
    }

    /**
     * The level and why: `badge` is the Phil-IRI name shown as a coloured label (none for a non-reader), `title` the words
     * after it, `text` the explanation under it.
     *
     * @param  array<string, mixed>|null  $own  the story of the child's own grade, when they reached it
     * @return array{badge: ?string, badgeBand: ?string, title: string, text: string}
     */
    private static function summary(ReadingCheck $check, string $name, int $grade, ?array $own, bool $reachedWords): array
    {
        if ($check->band === 'non') {
            return [
                'badge' => null,
                'badgeBand' => null,
                'title' => 'Non-reader.',
                'text' => "{$name} did not reach the stories: ".($reachedWords ? 'the words part ended the check' : 'the letters part ended the check')
                    .'. Phil-IRI gives a non-reader a listening test and no number (p. 6); this app has no listening test yet.',
            ];
        }

        if ($own) {
            return [
                'badge' => PhilIri::label($check->band),
                'badgeBand' => (string) $check->band,
                'title' => "on the Grade {$grade} story, {$name}'s own grade.",
                'text' => 'Phil-IRI reports the level on the grade level passage (Manual p. 10 to 11).',
            ];
        }

        return [
            'badge' => ReadingLevel::name('frustration'),
            'badgeBand' => 'frustration',
            'title' => "before the Grade {$grade} story.",
            'text' => "The check stopped on an easier story, so {$name} did not read the Grade {$grade} story. A passage below grade level at the ".ReadingLevel::name('frustration').' level means the grade level passage is at that level too.',
        ];
    }

    /**
     * @param  array<string, mixed>|null  $p
     * @return array{title: string, score: string, detail: ?string}
     */
    private static function part(string $title, ?array $p, float $goOn): array
    {
        if (! $p) {
            return ['title' => $title, 'score' => 'Not reached', 'detail' => null];
        }

        $unsure = (int) ($p['notSure'] ?? 0);

        return [
            'title' => $title,
            'score' => "{$p['correct']} of ".($p['total'] - $unsure),
            'detail' => self::number($p['percent']).'%'.($unsure > 0 ? ", {$unsure} not heard clearly, left out" : '').'. '
                .($p['passed'] ? 'Went on.' : 'Under '.self::number($goOn).'%, the check ended here.'),
        ];
    }

    /**
     * @param  array<string, mixed>  $s  one story as LearnerDiagnosticService saved it
     * @return array<string, mixed>
     */
    private static function story(array $s, int $grade): array
    {
        $questions = $s['questions'] ?? null;
        $unsure = (int) ($s['notSure'] ?? 0);
        $miscues = $s['miscues'];
        $byKind = collect($questions['items'] ?? [])->groupBy('kind');

        return [
            'grade' => (int) $s['grade'],
            'own' => (int) $s['grade'] === $grade,
            'title' => "Grade {$s['grade']}: {$s['title']}",
            'words' => "{$s['counted']} words".($unsure > 0 ? " ({$unsure} not heard clearly, left out)" : ''),
            'miscues' => (string) $miscues['total'],
            'miscuesDetail' => "read as another word {$miscues['substitution']}, left out {$miscues['omission']}, added {$miscues['insertion']}",
            'wordReading' => self::number($s['wordScore']).'% '.PhilIri::label($s['wordBand']),
            'wordFormula' => "({$s['counted']} − {$miscues['total']}) ÷ {$s['counted']} × 100",
            // Null when the questions were not asked (a phone app made before them): `notAsked` then says so.
            'questions' => $questions ? "{$questions['correct']} of {$questions['total']}" : null,
            'kinds' => $questions ? collect(self::KINDS)
                ->filter(fn (string $label, string $kind) => $byKind->has($kind))
                ->map(fn (string $label, string $kind) => "{$label} ".$byKind[$kind]->where('correct', true)->count().'/'.$byKind[$kind]->count())
                ->implode(', ') : null,
            'comprehension' => $questions ? self::number($s['comprehension']).'% '.PhilIri::label($s['comprehensionBand']) : null,
            'comprehensionFormula' => $questions ? "{$questions['correct']} ÷ {$questions['total']} × 100" : null,
            'notAsked' => $questions ? null : 'read on a phone app made before the questions; level from word reading only',
            'level' => PhilIri::label($s['profile']),
            'profile' => (string) $s['profile'],
            'speed' => $s['speed'] !== null ? "{$s['speed']} words a minute" : 'Unknown',
            'speedFormula' => $s['seconds'] !== null ? "{$s['words']} × 60 ÷ ".self::number($s['seconds']).' s' : '',
            'answers' => collect($questions['items'] ?? [])->values()->map(fn (array $q, int $n) => [
                'kind' => self::KINDS[$q['kind']] ?? (string) $q['kind'],
                'question' => ($n + 1).'. '.$q['question'],
                'answered' => 'Answered: '.($q['picked'] ?? 'no answer'),
                'correct' => (bool) $q['correct'],
                'verdict' => $q['correct'] ? 'right' : 'not right (the answer: '.$q['answer'].')',
                'lookedBack' => $q['lookedBack'] ? ', LB (looked back at the story)' : '',
            ])->all(),
        ];
    }

    /** A number with at most one decimal and no trailing zero: 80, 93.3. */
    private static function number(float|int|string|null $n): string
    {
        return rtrim(rtrim(number_format((float) $n, 1, '.', ''), '0'), '.');
    }
}
