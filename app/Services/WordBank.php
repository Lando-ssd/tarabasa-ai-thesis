<?php

namespace App\Services;

use App\Models\Learner;
use App\Models\PersonalWordBank;
use App\Models\ReadingSession;
use App\Support\ErrorPatterns;
use App\Support\LearnerClock;

/**
 * A child's own word bank, kept up to date after every scored reading: one row per word, so what is
 * counted is words and not repeats.
 *
 *  - A word the child misses goes in as Struggling (or goes back to Struggling if they had improved).
 *  - A word already in the bank that they now read correctly earns a dot: Improving after the first,
 *    Mastered after three, so a word is practised again soon after a miss, then less and less (spaced
 *    review) instead of forever. At most one dot a day, so learning a word takes three different days,
 *    whether it was read in a scored reading or in "My words" (App\Services\MyWords).
 *  - Every missed word is kept (the panel asked for all of them to be visible to the child).
 *  - A word a teacher or parent removed stays removed: a later miss does not bring it back.
 *  - A word the app was only "not sure" about is never added (see App\Support\NotSure), and a word
 *    that is not in the bank is not added just for being right.
 *
 * Games and the activity picker read this bank, so what a child practises is what they actually miss.
 */
class WordBank
{
    /** Days a bank word must be read right before it counts as Mastered. */
    public const MASTERED_AFTER = 3;

    /**
     * @param  array<int, array<string, mixed>>  $feedback  the reading's word_feedback
     */
    public function record(Learner $learner, ReadingSession $session, array $feedback): void
    {
        $seen = [];

        foreach ($feedback as $entry) {
            $word = strtolower(trim((string) ($entry['reference'] ?? '')));
            if ($word === '' || isset($seen[$word]) || ! preg_match("/^[a-z']{1,40}$/", $word)) {
                continue;
            }

            $row = PersonalWordBank::where('learner_id', $learner->id)->where('word', $word)->first();

            if ($row?->removed_at !== null) {
                continue;
            }

            if (ErrorPatterns::classify((array) $entry) !== null) {
                $seen[$word] = true;

                // A miss: new, or back to Struggling.
                PersonalWordBank::updateOrCreate(
                    ['learner_id' => $learner->id, 'word' => $word],
                    ['session_id' => $session->id, 'mastery_status' => 'Struggling', 'times_drilled' => 0, 'last_reviewed' => now(), 'practised_on' => null]
                );

                continue;
            }

            if (($entry['status'] ?? 'correct') === 'correct' && empty($entry['unsure']) && $row !== null && $row->mastery_status !== 'Mastered') {
                $seen[$word] = true;
                $this->giveDot($row);
            }
        }
    }

    /** One dot for reading a bank word right, at most one a day (Manila). The update only matches when today's dot is not there yet, so two quick tries cannot add two. */
    public function giveDot(PersonalWordBank $entry): void
    {
        if ($entry->mastery_status === 'Mastered') {
            return;
        }

        $today = LearnerClock::now()->toDateString();
        $dots = (int) $entry->times_drilled + 1;

        PersonalWordBank::whereKey($entry->id)
            ->where(fn ($q) => $q->whereNull('practised_on')->orWhere('practised_on', '!=', $today))
            ->update([
                'times_drilled' => $dots,
                'mastery_status' => $dots >= self::MASTERED_AFTER ? 'Mastered' : 'Improving',
                'practised_on' => $today,
                'last_reviewed' => now(),
            ]);
    }

    /**
     * The words a game should practise first for this child: Struggling words, then Improving ones
     * that are due another look, each kept to the level's length.
     *
     * @return \Illuminate\Support\Collection<int, string>
     */
    public function practiceWords(Learner $learner): \Illuminate\Support\Collection
    {
        return PersonalWordBank::where('learner_id', $learner->id)
            ->toPractise()
            ->get()
            ->sortBy(fn ($r) => [$r->mastery_status === 'Struggling' ? 0 : 1, $r->last_reviewed?->timestamp ?? 0])
            ->pluck('word')
            ->map(fn ($w) => strtolower(trim($w)))
            ->unique()
            ->values();
    }
}
