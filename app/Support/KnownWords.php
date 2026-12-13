<?php

namespace App\Support;

use App\Services\PracticeGameService;

/**
 * The words the app itself teaches (its own word lists, sentences and stories in config). What the listening service
 * heard is shown back to a child only when it is one of these, so a misheard recording can never put a strange or rude
 * word on a child's screen.
 */
class KnownWords
{
    private const LISTS = ['reading_words', 'sound_hunt', 'diagnostic_bank', 'syllable_method', 'practice_sentences', 'library'];

    /** @var array<string, true>|null */
    private static ?array $words = null;

    public static function has(string $word): bool
    {
        if (self::$words === null) {
            self::$words = [];
            $values = array_map(fn (string $list) => (array) config($list, []), self::LISTS);
            $values[] = PracticeGameService::WORD_LEVEL_LISTS;
            $values[] = PracticeGameService::TRAIN_CARS;

            array_walk_recursive($values, function ($value) {
                if (is_string($value) && preg_match_all("/[a-z']+/i", $value, $found)) {
                    foreach ($found[0] as $one) {
                        self::$words[strtolower($one)] = true;
                    }
                }
            });
        }

        return isset(self::$words[strtolower(trim($word))]);
    }
}
