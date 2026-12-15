<?php

namespace App\Services;

use App\Models\Learner;
use App\Models\PracticeItem;
use App\Models\PracticeItemHide;
use App\Models\PracticeTopic;
use App\Models\Teacher;
use App\Support\KnownWords;
use App\Support\LearnerClock;
use App\Support\PracticeRules;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * The words and sentences the Practice Games use, and who may change them. The website and the phone API both call this, so the rules
 * cannot disagree (the checks themselves are App\Support\PracticeRules, the numbers are in config/practice_material.php).
 *
 *   A Teacher  adds, removes and re-topics their OWN words and sentences, and hides or brings back a starter item for their class.
 *   The Admin  edits the starter set for everyone and keeps the topic list, with a record of the expert each topic was chosen with.
 *   A game     reads poolsFor(): the starter set, the class's own items and the items of the topics the child likes.
 *
 * A refusal is a ValidationException (a 422 for the phone, a message on the page for the website).
 */
class PracticeMaterial
{
    // ------------------------------------------------------------------ what a game reads

    /**
     * Everything one child's games can draw from, by level. "starter" is the Admin's set minus what this child's Teacher hid; "class" is the Teacher's
     * own items; "topic" is the words (starter or the Teacher's own) of the topics the child likes. A child with no class has only starter and topic words.
     *
     * @return array{words: array<int, array{starter: list<string>, class: list<string>, topic: list<string>}>, sentences: array<int, array{starter: list<string>, class: list<string>}>}
     */
    public function poolsFor(Learner $learner): array
    {
        $teacherId = $learner->schoolClass?->teacher_id;
        $topics = array_values(array_filter((array) $learner->interests, 'is_string'));
        $hidden = $teacherId !== null ? PracticeItemHide::where('teacher_id', $teacherId)->pluck('practice_item_id')->all() : [];

        $items = PracticeItem::query()
            ->where(fn ($q) => $q->whereNull('teacher_id')->when($teacherId !== null, fn ($w) => $w->orWhere('teacher_id', $teacherId)))
            ->orderBy('id')
            ->get();

        $out = ['words' => [], 'sentences' => []];
        foreach ([1, 2, 3] as $level) {
            $out['words'][$level] = ['starter' => [], 'class' => [], 'topic' => []];
            $out['sentences'][$level] = ['starter' => [], 'class' => []];
        }

        foreach ($items as $item) {
            $own = $item->teacher_id !== null;
            if (! $own && in_array($item->id, $hidden, true)) {
                continue;
            }
            $level = (int) $item->level;
            if (! isset($out['words'][$level])) {
                continue;
            }

            if ($item->kind === PracticeItem::WORD) {
                $out['words'][$level][$own ? 'class' : 'starter'][] = $item->text;
                if ($item->topic_key !== null && in_array($item->topic_key, $topics, true)) {
                    $out['words'][$level]['topic'][] = $item->text;
                }
            } else {
                $out['sentences'][$level][$own ? 'class' : 'starter'][] = $item->text;
            }
        }

        return $out;
    }

    // ------------------------------------------------------------------ a Teacher's own items

    public function addWord(Teacher $teacher, string $raw, ?string $topicKey = null): PracticeItem
    {
        $check = PracticeRules::word($raw);
        $this->refuseUnless($check, 'word');
        $topic = $this->topicOrFail($topicKey, 'word');
        $this->refuseWordDuplicate($check['text'], $teacher->id);
        $this->refuseOverLimit($teacher, PracticeItem::WORD, 'word');

        return PracticeItem::create(['kind' => PracticeItem::WORD, 'text' => $check['text'], 'level' => $check['level'], 'topic_key' => $topic, 'teacher_id' => $teacher->id]);
    }

    public function addSentence(Teacher $teacher, string $raw): PracticeItem
    {
        $check = PracticeRules::sentence($raw);
        $this->refuseUnless($check, 'sentence');
        $this->refuseSentenceDuplicate($check['text'], $teacher->id);
        $this->refuseOverLimit($teacher, PracticeItem::SENTENCE, 'sentence');

        return PracticeItem::create(['kind' => PracticeItem::SENTENCE, 'text' => $check['text'], 'level' => $check['level'], 'topic_key' => null, 'teacher_id' => $teacher->id]);
    }

    /** Takes one of the Teacher's own items away. A starter item, or another Teacher's, is not theirs to remove. */
    public function remove(Teacher $teacher, PracticeItem $item): void
    {
        abort_unless($item->teacher_id === $teacher->id, 404);
        $item->delete();
    }

    /** Hides a starter item for this Teacher's class, unless that would leave the level too few to play with. */
    public function hide(Teacher $teacher, PracticeItem $item): void
    {
        abort_unless($item->isStarter(), 404);

        if (PracticeItemHide::where(['teacher_id' => $teacher->id, 'practice_item_id' => $item->id])->exists()) {
            return;
        }

        $min = (int) config('practice_material.min_starter.'.$item->kind);
        $visible = $this->visibleStarterCount($teacher->id, $item->kind, (int) $item->level);
        if ($visible - 1 < $min) {
            throw ValidationException::withMessages(['item' => "Keep at least {$min} starter ".($item->kind === PracticeItem::WORD ? 'words' : 'sentences').' in each level, so every game has enough to use.']);
        }

        PracticeItemHide::create(['teacher_id' => $teacher->id, 'practice_item_id' => $item->id]);
    }

    public function unhide(Teacher $teacher, PracticeItem $item): void
    {
        abort_unless($item->isStarter(), 404);
        PracticeItemHide::where(['teacher_id' => $teacher->id, 'practice_item_id' => $item->id])->delete();
    }

    /** Puts a word into a topic (or none). A Teacher may only do it to their own words; the Admin to starter words. */
    public function setTopic(PracticeItem $item, ?string $topicKey, ?Teacher $teacher = null): void
    {
        abort_unless($item->kind === PracticeItem::WORD, 404);
        abort_unless($teacher === null ? $item->isStarter() : $item->teacher_id === $teacher->id, 404);

        $item->update(['topic_key' => $this->topicOrFail($topicKey, 'topic')]);
        $this->startersChanged();
    }

    // ------------------------------------------------------------------ the Admin's starter set and topics

    public function addStarter(string $kind, string $raw, ?string $topicKey = null): PracticeItem
    {
        if ($kind === PracticeItem::WORD) {
            $check = PracticeRules::word($raw);
            $this->refuseUnless($check, 'word');
            $topic = $this->topicOrFail($topicKey, 'word');
            $this->refuseWordDuplicate($check['text'], null);
        } else {
            $check = PracticeRules::sentence($raw);
            $this->refuseUnless($check, 'sentence');
            $topic = null;
            $this->refuseSentenceDuplicate($check['text'], null);
        }

        $item = PracticeItem::create(['kind' => $kind, 'text' => $check['text'], 'level' => $check['level'], 'topic_key' => $topic, 'teacher_id' => null]);
        $this->startersChanged();

        return $item;
    }

    /** Removes a starter item for every class, unless that would leave the level too few to play with. */
    public function removeStarter(PracticeItem $item): void
    {
        abort_unless($item->isStarter(), 404);

        $min = (int) config('practice_material.min_starter.'.$item->kind);
        $left = PracticeItem::starter()->ofKind($item->kind)->where('level', $item->level)->count() - 1;
        if ($left < $min) {
            throw ValidationException::withMessages(['item' => "A level keeps at least {$min} starter ".($item->kind === PracticeItem::WORD ? 'words' : 'sentences').', so every game has enough to use.']);
        }

        $item->delete();
        $this->startersChanged();
    }

    /** A new topic. It starts as "waiting for the expert": nobody has chosen it with anyone yet. */
    public function addTopic(string $raw): PracticeTopic
    {
        $name = trim(preg_replace('/\s+/', ' ', $raw) ?? '');
        $max = (int) config('practice_material.topic_name_max');

        if ($name === '' || ! preg_match('/^[A-Za-z][A-Za-z ]*$/', $name) || strlen($name) > $max) {
            throw ValidationException::withMessages(['topic' => "A topic is a name of letters, up to {$max} long, for example Weather."]);
        }

        $key = Str::slug($name);
        if (PracticeTopic::where('key', $key)->exists() || PracticeTopic::whereRaw('lower(name) = ?', [strtolower($name)])->exists()) {
            throw ValidationException::withMessages(['topic' => 'This topic is already in the list.']);
        }

        $topic = PracticeTopic::create(['key' => $key, 'name' => ucfirst($name), 'status' => PracticeTopic::WAITING, 'sort' => (int) PracticeTopic::max('sort') + 1]);
        PracticeTopic::forgetOptions();

        return $topic;
    }

    /** Writes down who a topic was chosen with: the expert's name, role and the date. The topic is then confirmed. */
    public function recordExpert(PracticeTopic $topic, string $name, string $role, string $date): PracticeTopic
    {
        $name = trim(preg_replace('/\s+/', ' ', $name) ?? '');
        $maxName = (int) config('practice_material.expert_name_max');

        if ($name === '' || strlen($name) > $maxName || ! preg_match("/^[\\p{L}][\\p{L}\\p{M}\\s.'-]*$/u", $name)) {
            throw ValidationException::withMessages(['chosen_by' => "Write the expert's name (letters, up to {$maxName} long)."]);
        }
        if (! in_array($role, (array) config('practice_material.expert_roles'), true)) {
            throw ValidationException::withMessages(['chosen_role' => 'Pick the expert\'s role from the list.']);
        }

        try {
            $on = \Illuminate\Support\Carbon::createFromFormat('!Y-m-d', $date, LearnerClock::timezone());
        } catch (\Throwable) {
            $on = null;
        }
        if (! $on || $on->format('Y-m-d') !== $date) {
            throw ValidationException::withMessages(['chosen_on' => 'Pick the date you asked the expert.']);
        }
        if ($on->gt(LearnerClock::now()->startOfDay())) {
            throw ValidationException::withMessages(['chosen_on' => 'The date cannot be in the future.']);
        }

        $topic->update(['status' => PracticeTopic::CONFIRMED, 'chosen_by' => $name, 'chosen_role' => $role, 'chosen_on' => $on->toDateString()]);

        return $topic;
    }

    // ------------------------------------------------------------------ what a screen shows

    /**
     * One Teacher's view: for each level, the starter items (marked hidden or not) and their own, plus the topics with their words.
     *
     * @return array{words: array<int, list<array<string, mixed>>>, sentences: array<int, list<array<string, mixed>>>, topics: list<array<string, mixed>>, counts: array{words: int, sentences: int}, limits: array<string, int>}
     */
    public function forTeacher(Teacher $teacher): array
    {
        $topicNames = PracticeTopic::options();
        $hidden = PracticeItemHide::where('teacher_id', $teacher->id)->pluck('practice_item_id')->all();
        $items = PracticeItem::query()->where(fn ($q) => $q->whereNull('teacher_id')->orWhere('teacher_id', $teacher->id))->orderBy('id')->get();

        $words = [1 => [], 2 => [], 3 => []];
        $sentences = [1 => [], 2 => [], 3 => []];
        $byTopic = [];
        foreach ($items as $item) {
            $own = $item->teacher_id !== null;
            $row = [
                'id' => $item->id, 'text' => $item->text, 'level' => (int) $item->level, 'mine' => $own,
                'hidden' => ! $own && in_array($item->id, $hidden, true),
                'topic' => $item->topic_key, 'topicName' => $item->topic_key !== null ? ($topicNames[$item->topic_key] ?? null) : null,
            ];
            if ($item->kind === PracticeItem::WORD) {
                $words[(int) $item->level][] = $row;
                if ($item->topic_key !== null && ! $row['hidden']) {
                    $byTopic[$item->topic_key][] = $row;
                }
            } else {
                $sentences[(int) $item->level][] = $row;
            }
        }

        $topics = PracticeTopic::query()->ordered()->get()->map(fn (PracticeTopic $t) => [
            'key' => $t->key, 'name' => $t->name, 'status' => $t->status, 'badge' => $t->badge(), 'statusLine' => $t->statusLine(), 'explain' => $t->explain(), 'words' => $byTopic[$t->key] ?? [],
        ])->all();

        return [
            'words' => $words, 'sentences' => $sentences, 'topics' => $topics,
            'counts' => [
                'words' => PracticeItem::ownedBy($teacher->id)->ofKind(PracticeItem::WORD)->count(),
                'sentences' => PracticeItem::ownedBy($teacher->id)->ofKind(PracticeItem::SENTENCE)->count(),
            ],
            'limits' => (array) config('practice_material.teacher_limits'),
        ];
    }

    /** The topics a parent can tick for a child, and a Teacher can put a word in: key and name, in the Admin's order. */
    public function topicOptions(): array
    {
        return PracticeTopic::options();
    }

    // ------------------------------------------------------------------ the checks

    private function refuseUnless(array $check, string $field): void
    {
        if (! $check['ok']) {
            throw ValidationException::withMessages([$field => $check['message']]);
        }
    }

    private function topicOrFail(?string $key, string $field): ?string
    {
        if ($key === null || $key === '') {
            return null;
        }
        if (! PracticeTopic::where('key', $key)->exists()) {
            throw ValidationException::withMessages([$field => 'Pick a topic from the list.']);
        }

        return $key;
    }

    private function refuseWordDuplicate(string $word, ?int $teacherId): void
    {
        $starter = PracticeItem::starter()->ofKind(PracticeItem::WORD)->where('text', $word)->first();
        if ($starter !== null) {
            $hid = $teacherId !== null && PracticeItemHide::where(['teacher_id' => $teacherId, 'practice_item_id' => $starter->id])->exists();
            throw ValidationException::withMessages(['word' => $hid ? 'This is a starter word you hid. Press it to bring it back.' : 'This word is already in the list.']);
        }
        if ($teacherId !== null && PracticeItem::ownedBy($teacherId)->ofKind(PracticeItem::WORD)->where('text', $word)->exists()) {
            throw ValidationException::withMessages(['word' => 'This word is already in the list.']);
        }
    }

    private function refuseSentenceDuplicate(string $sentence, ?int $teacherId): void
    {
        $key = PracticeRules::sentenceKey($sentence);
        $existing = PracticeItem::ofKind(PracticeItem::SENTENCE)
            ->where(fn ($q) => $q->whereNull('teacher_id')->when($teacherId !== null, fn ($w) => $w->orWhere('teacher_id', $teacherId)))
            ->pluck('text');

        foreach ($existing as $text) {
            if (PracticeRules::sentenceKey($text) === $key) {
                throw ValidationException::withMessages(['sentence' => 'This sentence is already in the list.']);
            }
        }
    }

    private function refuseOverLimit(Teacher $teacher, string $kind, string $field): void
    {
        $limit = (int) config('practice_material.teacher_limits.'.$kind);
        if (PracticeItem::ownedBy($teacher->id)->ofKind($kind)->count() >= $limit) {
            throw ValidationException::withMessages([$field => "You have {$limit} of your own ".($kind === PracticeItem::WORD ? 'words' : 'sentences').'. Remove one to add another.']);
        }
    }

    private function visibleStarterCount(int $teacherId, string $kind, int $level): int
    {
        $ids = PracticeItem::starter()->ofKind($kind)->where('level', $level)->pluck('id');
        $hidden = PracticeItemHide::where('teacher_id', $teacherId)->whereIn('practice_item_id', $ids)->count();

        return $ids->count() - $hidden;
    }

    /** The words a child may be shown back ("Tara heard ...") come from the starter set, so a change to it has to be seen at once. */
    private function startersChanged(): void
    {
        KnownWords::forget();
    }
}
