<?php

namespace App\Support;

use App\Models\Learner;
use App\Models\ReadingCheck;

/**
 * "Why this step": a finished first reading check explained to a Parent (approved by the owner on 2026-12-04). The website draws
 * it as a window and the phone as a screen, both from this one array, so the two can never say different things.
 *
 * It only explains what LearnerDiagnosticService already decided; nothing here changes a level. The numbers come from
 * config/diagnostic.php (`check`) and config/progression.php. The words are the parent's language (__()); step names stay English.
 * The teacher's record (partials/check-record) is separate and keeps the Phil-IRI words.
 */
class CheckExplanation
{
    /** Phil-IRI's three levels, in the plain words a parent reads. */
    private const BAND = ['independent' => 'easy', 'instructional' => 'just', 'frustration' => 'hard'];

    /** @return array<string, mixed> */
    public static function build(ReadingCheck $check, Learner $learner): array
    {
        $name = $learner->first_name;
        $grade = max(1, min(3, (int) preg_replace('/\D/', '', (string) $check->grade_level)));
        $rung = (int) $check->start_rung;
        $stepNo = ReadingLevel::stepForRung($rung);
        $step = ReadingLevel::STEPS[$stepNo]['name'];
        $parts = collect($check->parts ?? [])->keyBy('part');
        $stories = array_map(fn (array $s) => self::story($s, $name, $grade), array_values($check->stories ?? []));
        $starts = self::starts($rung);

        return [
            'eyebrow' => __('First reading check, :date', ['date' => $check->finished_at->timezone('Asia/Manila')->format('M j, Y')]),
            'title' => __('Why :name is a :step', ['name' => $name, 'step' => $step]),
            'stepNo' => $stepNo,
            'stepOf' => __('Step :n of 4', ['n' => $stepNo]),
            'step' => $step,
            'line' => match ($stepNo) {
                1 => __(':name is learning the names of letters.', ['name' => $name]),
                2 => __(':name knows the letters and is learning to read short words.', ['name' => $name]),
                3 => __(':name reads short words and is learning to read sentences.', ['name' => $name]),
                default => __(':name reads short stories and understands them.', ['name' => $name]),
            },
            'starts' => __('Practice starts with :what.', ['what' => $starts]),
            'compare' => self::compare($name, $grade, $stories, $starts),
            'headings' => [
                'steps' => __('The four steps'),
                'step' => __('Step'),
                'can' => __('Can do'),
                'saw' => __('The check saw'),
                'how' => __('How the step was worked out'),
                'wordsRight' => __('Words read right'),
                'questionsRight' => __('Questions right'),
                'lower' => __('The lower of the two counts:'),
                'seeQuestions' => __('See the questions'),
                'next' => __('What happens next'),
                'home' => __('To practise at home'),
                'homeNote' => __('Read these together.'),
                'legend' => __('Each story gets one of these:'),
                'close' => __('Close'),
            ],
            'bands' => self::bands(),
            'rubric' => self::rubric($stepNo),
            'parts' => collect(['letters', 'words'])->filter(fn (string $k) => $parts->has($k))->map(fn (string $k) => self::part($parts[$k]))->values()->all(),
            'stories' => $stories,
            'notReached' => self::notReached($parts->all(), $stories),
            'next' => self::next($name, $starts),
            'home' => self::home($check),
            'basis' => __("How it is decided: each story is scored like DepEd's Phil-IRI, and the lower of words and questions counts. The 7 of 10 line for letters and words is the team's own choice. Words not heard clearly are never counted as wrong."),
        ];
    }

    private static function bands(): array
    {
        return ['easy' => __('Easy'), 'just' => __('Just right'), 'hard' => __('Too hard for now')];
    }

    /** Where practice starts for a rung of the ladder. */
    private static function starts(int $rung): string
    {
        return match (true) {
            $rung <= 0 => __('letters'),
            $rung === 1 => __('short words'),
            $rung <= 3 => __('short sentences'),
            default => __('Grade :grade stories', ['grade' => min(3, $rung - 3)]),
        };
    }

    /** The line that sets the child beside the stories of their own grade. */
    private static function compare(string $name, int $grade, array $stories, string $starts): string
    {
        $own = collect($stories)->firstWhere('grade', $grade);

        if ($own !== null) {
            $words = ['grade' => $grade, 'name' => $name];

            return match ($own['band']) {
                'easy' => __('Grade :grade stories: easy. :name reads them on their own.', $words),
                'just' => __('Grade :grade stories: just right. :name reads them with some help.', $words),
                default => __('Grade :grade stories: too hard for now. The teacher will help :name get there.', $words),
            };
        }

        return $stories === []
            ? __('Grade :grade stories come after :what. The teacher will help :name get there.', ['grade' => $grade, 'what' => $starts, 'name' => $name])
            : __('Grade :grade stories: not reached yet. The teacher will help :name get there.', ['grade' => $grade, 'name' => $name]);
    }

    /** The four steps, what each means and what the check had to see. The child's own step is marked. */
    private static function rubric(int $here): array
    {
        $n = ['n' => self::needed(10), 'total' => 10];
        $rows = [
            1 => [__('Learning the names of letters.'), __('Fewer than :n of :total letters right.', $n)],
            2 => [__('Knows letters, learning to read short words.'), __(':n or more letters right, then fewer than :n of :total words.', $n)],
            3 => [__('Reads short words, learning to read sentences.'), __(':n or more words right, then the Grade 1 story was too hard for now.', $n)],
            4 => [__('Reads short stories and understands them.'), __('The Grade 1 story, or a harder one, was just right or easy.')],
        ];

        return array_map(fn (int $no) => [
            'no' => $no, 'name' => ReadingLevel::STEPS[$no]['name'], 'can' => $rows[$no][0], 'saw' => $rows[$no][1], 'here' => $no === $here,
        ], array_keys($rows));
    }

    /** How many of `$total` goes on to the next part. */
    private static function needed(int $total): int
    {
        return (int) ceil($total * (float) config('diagnostic.check.go_on_at') / 100);
    }

    /** The letters or the words part: each one, which were missed, and the sum. */
    private static function part(array $p): array
    {
        $letters = $p['part'] === 'letters';
        $notSure = (int) ($p['notSure'] ?? 0);
        $counted = max(0, (int) $p['total'] - $notSure);
        $right = (int) $p['correct'];

        return [
            'title' => $letters ? __('Letters') : __('Short words'),
            'sub' => $letters ? __('Say the name of each letter') : __('Read each word out loud'),
            'items' => array_map(fn (array $i) => [
                'text' => $i['text'],
                'missed' => $i['state'] === 'missed',
                'note' => match (true) {
                    $i['state'] === 'unsure' => __('not heard clearly'),
                    $i['state'] !== 'missed' => null,
                    $i['heard'] === null => __('skipped'),
                    $letters => __('heard :word', ['word' => $i['heard']]),
                    default => __('said :word', ['word' => $i['heard']]),
                },
            ], $p['items'] ?? []),
            'score' => __(':right of :total', ['right' => $right, 'total' => $counted]),
            'math' => "{$right} ÷ {$counted} × 100 = ".self::number($p['percent']).'%',
            'leftOut' => $notSure > 0 ? __(':count not heard clearly, left out', ['count' => $notSure]) : null,
            'need' => __('Needed to go on: :n of :total.', ['n' => self::needed((int) $p['total']), 'total' => (int) $p['total']]),
            'passed' => (bool) $p['passed'],
            'status' => $p['passed'] ? __('Went on') : __('The check stopped here'),
        ];
    }

    /** One story: the two sums, the lower of them, the missed words and each question. */
    private static function story(array $s, string $name, int $grade): array
    {
        $bands = self::bands();
        $band = self::BAND[$s['profile']];
        $right = max(0, (int) $s['counted'] - (int) $s['miscues']['total']);
        $questions = $s['questions'] ?? null;
        $kinds = ['literal' => __('Found in the story'), 'inferential' => __('Thinking about it'), 'critical' => __('What the child thinks')];

        $sub = $questions
            ? __(':words words read out loud, then :count questions', ['words' => $s['words'], 'count' => $questions['total']])
            : __(':words words read out loud', ['words' => $s['words']]);

        return [
            'grade' => (int) $s['grade'],
            'title' => __('Grade :grade story: :title', ['grade' => $s['grade'], 'title' => $s['title']]),
            'sub' => (int) $s['grade'] === $grade ? $sub.' ('.__(":name's grade", ['name' => $name]).')' : $sub,
            'band' => $band,
            'bandLabel' => $bands[$band],
            'words' => [
                'score' => __(':right of :total', ['right' => $right, 'total' => $s['counted']]),
                'math' => "{$right} ÷ {$s['counted']} × 100 = ".self::number($s['wordScore']).'%',
                'scale' => self::scale('word_reading', self::BAND[$s['wordBand']]),
            ],
            'questions' => $questions === null || $s['comprehension'] === null ? null : [
                'score' => __(':right of :total', ['right' => $questions['correct'], 'total' => $questions['total']]),
                'math' => "{$questions['correct']} ÷ {$questions['total']} × 100 = ".self::number($s['comprehension']).'%',
                'scale' => self::scale('comprehension', self::BAND[$s['comprehensionBand']]),
                'items' => array_map(fn (array $q, int $i) => [
                    'kind' => $kinds[$q['kind']] ?? $kinds['literal'],
                    'question' => ($i + 1).'. '.$q['question'],
                    'chose' => $q['picked'] === null ? __(':name did not answer.', ['name' => $name]) : __(':name chose: :picked.', ['name' => $name, 'picked' => rtrim((string) $q['picked'], '.')]),
                    'correct' => (bool) $q['correct'],
                    'verdict' => $q['correct'] ? __('Right') : __('Not right. The answer: :answer', ['answer' => rtrim((string) $q['answer'], '.')]),
                    'lookedBack' => $q['lookedBack'] ? __('Looked back at the story first.') : null,
                ], $questions['items'], array_keys($questions['items'])),
            ],
            'missedTitle' => __('Missed words (:count)', ['count' => count($s['missed'] ?? [])]),
            'missed' => array_map(fn (array $m) => [
                'word' => $m['word'],
                'note' => $m['heard'] === null ? __('skipped') : __('said :word', ['word' => $m['heard']]),
            ], $s['missed'] ?? []),
            'stopped' => $band === 'hard',
        ];
    }

    /** The three ranges of a measure, lowest first, with the one this score fell in marked. */
    private static function scale(string $measure, string $at): array
    {
        $line = config('diagnostic.check.'.$measure);
        $bands = self::bands();
        $ranges = [
            'hard' => __('under :n%', ['n' => $line['instructional']]),
            'just' => __(':from to :to%', ['from' => $line['instructional'], 'to' => $line['independent'] - 1]),
            'easy' => __(':n% and up', ['n' => $line['independent']]),
        ];

        return array_map(fn (string $b) => ['band' => $b, 'label' => $bands[$b], 'range' => $ranges[$b], 'here' => $b === $at], array_keys($ranges));
    }

    /** What the check did not get to, in one line, or null when it went all the way. */
    private static function notReached(array $parts, array $stories): ?string
    {
        $n = ['n' => self::needed(10), 'total' => 10];

        if (! isset($parts['words'])) {
            return __('Not reached: the words. They come after :n of :total letters.', $n);
        }
        if ($stories === []) {
            return __('Not reached: the stories. They come after :n of :total words.', $n);
        }
        $last = end($stories);

        return $last['stopped'] && $last['grade'] < 3 ? __('Not reached: harder stories. The check stops at the first one that is too hard for now.') : null;
    }

    /** @return list<string> */
    private static function next(string $name, string $starts): array
    {
        $rules = config('progression');

        return [
            __('Practice starts with :what.', ['what' => $starts]),
            __(':name moves up a step after :count strong readings (:percent% or more) of at least :activities different activities.', [
                'name' => $name, 'count' => $rules['up_readings'], 'percent' => $rules['up_accuracy'], 'activities' => $rules['up_distinct_activities'],
            ]),
            __(':name moves down only after :count weak readings in a row (under :percent%). One reading never changes the step.', [
                'name' => $name, 'count' => $rules['down_readings'], 'percent' => $rules['down_accuracy'],
            ]),
        ];
    }

    /**
     * The letters and words to practise at home: what was missed in the check, each once.
     *
     * @return list<string>
     */
    private static function home(ReadingCheck $check): array
    {
        $words = [];

        foreach ($check->parts ?? [] as $p) {
            foreach ($p['items'] ?? [] as $i) {
                if ($i['state'] === 'missed') {
                    $words[] = $i['text'];
                }
            }
        }
        foreach ($check->stories ?? [] as $s) {
            foreach ($s['missed'] ?? [] as $m) {
                $words[] = $m['word'];
            }
        }

        $once = [];
        foreach ($words as $word) {
            $once[mb_strtolower($word)] ??= $word;
        }

        return array_slice(array_values($once), 0, 24);
    }

    private static function number(mixed $n): string
    {
        return rtrim(rtrim(number_format((float) $n, 1, '.', ''), '0'), '.');
    }
}
