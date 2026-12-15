<?php

namespace App\Support;

use App\Models\PracticeItem;
use App\Services\PracticeGameService;

/**
 * The words the app itself teaches (its own word lists and stories in config, and the starter set of practice words and sentences the
 * Admin keeps in the database). What the listening service heard is shown back to a child only when it is one of these, so a misheard
 * recording can never put a strange or rude word on a child's screen. A Teacher's own words are NOT counted: nobody but that Teacher
 * has read them.
 */
class KnownWords
{
    private const LISTS = ['reading_words', 'sound_hunt', 'diagnostic_bank', 'syllable_method', 'library'];

    /** @var array<string, true>|null */
    private static ?array $words = null;

    public static function has(string $word): bool
    {
        if (self::$words === null) {
            self::$words = [];
            $values = array_map(fn (string $list) => (array) config($list, []), self::LISTS);
            $values[] = PracticeGameService::TRAIN_CARS;
            // Before the database exists (a fresh install running its first migration) there is simply no starter set yet.
            $values[] = rescue(fn () => PracticeItem::starter()->pluck('text')->all(), [], false);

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

    /** Forget what was worked out, so the next call reads the starter set again (the Admin changed it, or a test did). */
    public static function forget(): void
    {
        self::$words = null;
    }
}
