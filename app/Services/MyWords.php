<?php

namespace App\Services;

use App\Models\Learner;
use App\Models\PersonalWordBank;
use App\Support\ErrorPatterns;
use App\Support\KnownWords;
use App\Support\WordPictures;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;

/**
 * "My words": the words a child missed in their readings, practised one at a time. It is practice like the games (no
 * points, streak or level), but a right try is remembered with a dot (WordBank::giveDot: one a day, shared with
 * scored readings), and the word is learned at WordBank::MASTERED_AFTER dots.
 * A teacher, or a parent when the child has no teacher, can remove a word; it stays removed.
 */
class MyWords
{
    public function __construct(private readonly PracticeGameService $games, private readonly WordBank $bank) {}

    /** How many words are waiting, for the card on the Games page. */
    public function count(Learner $learner): int
    {
        return PersonalWordBank::where('learner_id', $learner->id)->toPractise()->count();
    }

    public function learnedCount(Learner $learner): int
    {
        return PersonalWordBank::where('learner_id', $learner->id)->learned()->count();
    }

    /**
     * The words to practise, the ones still being missed first, then the longest waiting.
     *
     * @return Collection<int, array{id: int, word: string, note: string, dots: int, hasPicture: bool}>
     */
    public function toPractise(Learner $learner): Collection
    {
        return $this->inOrder(PersonalWordBank::where('learner_id', $learner->id)->toPractise()->with('session')->get())
            ->map(fn (PersonalWordBank $entry) => [
                'id' => $entry->id,
                'word' => $entry->word,
                'note' => $this->childNote($entry),
                'dots' => $this->dots($entry),
                // Only whether there is one: the picture itself is sent after a try.
                'hasPicture' => WordPictures::url($entry->word) !== null,
            ]);
    }

    /** @return Collection<int, array{word: string, picture: ?string}> */
    public function learned(Learner $learner, bool $forApp = false): Collection
    {
        return PersonalWordBank::where('learner_id', $learner->id)->learned()->orderByDesc('last_reviewed')->orderByDesc('id')->get()
            ->map(fn (PersonalWordBank $entry) => ['word' => $entry->word, 'picture' => WordPictures::url($entry->word, $forApp)]);
    }

    /**
     * The child read one of their words aloud. The word comes from the bank row, never from the device.
     *
     * @return array{status: 'heard'|'again'|'unavailable', matched: list<bool>, judged: bool, heard: ?string, dots: int, learned: bool, picture: ?string}
     */
    public function attempt(Learner $learner, PersonalWordBank $entry, UploadedFile $audio, ReadingAiClient $readingAi, bool $forApp = false): array
    {
        $result = $this->games->listen($learner, [$entry->word], 'word', $audio, $readingAi);

        if ($result['status'] === 'heard') {
            $this->bank->giveDot($entry);
            $entry->refresh();
        }

        // A picture, and what was heard, only when there was something to judge: the picture comes after a try.
        $judged = $result['feedback'] !== [];
        $heard = null;

        foreach ($result['feedback'] as $word) {
            if (($word['status'] ?? null) !== 'insertion') {
                $heard = empty($word['unsure']) ? strtolower(trim((string) ($word['spoken'] ?? ''))) : null;
                break;
            }
        }

        return [
            'status' => $result['status'],
            'matched' => $result['matched'],
            'judged' => $judged,
            'heard' => $heard !== null && $heard !== '' && KnownWords::has($heard) ? $heard : null,
            'dots' => $this->dots($entry),
            'learned' => $entry->mastery_status === 'Mastered',
            'picture' => $judged ? WordPictures::url($entry->word, $forApp) : null,
        ];
    }

    /**
     * A child's words as a teacher or parent reads them in the phone app: the ones to practise, and the ones removed.
     *
     * @return array{items: list<array{id: int, word: string, kind: string, heard: ?string, dots: int}>, removed: list<array{id: int, word: string}>}
     */
    public function adultList(Learner $learner, ?int $removedLimit = null): array
    {
        $bank = PersonalWordBank::where('learner_id', $learner->id)->forAdults()->with('session')->orderByDesc('last_reviewed')->orderBy('word')->get();
        $removed = $bank->whereNotNull('removed_at')->sortByDesc('removed_at');

        return [
            'items' => $bank->whereNull('removed_at')->map(function (PersonalWordBank $entry) {
                $how = $this->howItWasMissed($entry);

                return ['id' => $entry->id, 'word' => $entry->word, 'kind' => $how['kind'], 'heard' => $how['heard'], 'dots' => $this->dots($entry)];
            })->values()->all(),
            'removed' => ($removedLimit === null ? $removed : $removed->take($removedLimit))->map(fn (PersonalWordBank $entry) => ['id' => $entry->id, 'word' => $entry->word])->values()->all(),
        ];
    }

    /** A guardian may remove a word only while the child has no teacher to do it. */
    public function guardianMayRemove(Learner $learner): bool
    {
        return $learner->class_id === null;
    }

    public function remove(PersonalWordBank $entry): void
    {
        $entry->update(['removed_at' => now()]);
    }

    public function restore(PersonalWordBank $entry): void
    {
        $entry->update(['removed_at' => null]);
    }

    public function dots(PersonalWordBank $entry): int
    {
        return $entry->mastery_status === 'Mastered' ? WordBank::MASTERED_AFTER : min((int) $entry->times_drilled, WordBank::MASTERED_AFTER);
    }

    /**
     * What a teacher or parent reads about a word: what was heard in the reading it was missed in.
     *
     * @return array{kind: 'skipped'|'pieces'|'heard'|'missed', heard: ?string}
     */
    public function howItWasMissed(PersonalWordBank $entry): array
    {
        foreach ((array) $entry->session?->word_feedback as $word) {
            if (strtolower(trim((string) ($word['reference'] ?? ''))) !== strtolower($entry->word) || ErrorPatterns::classify((array) $word) === null) {
                continue;
            }

            if (($word['status'] ?? null) === 'deletion') {
                return ['kind' => 'skipped', 'heard' => null];
            }

            if (! empty($word['in_pieces'])) {
                return ['kind' => 'pieces', 'heard' => null];
            }

            $heard = strtolower(trim((string) ($word['spoken'] ?? '')));

            return $heard === '' ? ['kind' => 'missed', 'heard' => null] : ['kind' => 'heard', 'heard' => $heard];
        }

        return ['kind' => 'missed', 'heard' => null];
    }

    private function childNote(PersonalWordBank $entry): string
    {
        $how = $this->howItWasMissed($entry);

        return match (true) {
            $how['kind'] === 'skipped' => 'You skipped it',
            $how['kind'] === 'pieces' => 'Read in two parts',
            $how['kind'] === 'heard' && KnownWords::has($how['heard']) => "Tara heard “{$how['heard']}”",
            default => 'Not quite yet',
        };
    }

    /** @param  Collection<int, PersonalWordBank>  $entries */
    private function inOrder(Collection $entries): Collection
    {
        return $entries->sortBy(fn (PersonalWordBank $r) => [$r->mastery_status === 'Struggling' ? 0 : 1, $r->last_reviewed?->timestamp ?? 0, $r->id])->values();
    }
}
