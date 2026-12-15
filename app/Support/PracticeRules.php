<?php

namespace App\Support;

/**
 * The rules a practice word or sentence must follow, in one place for the website and the phone (the numbers are in
 * config/practice_material.php). Each check answers with a plain sentence a Teacher can read, so a refusal says why.
 *
 * A word is one word of 3 to 10 letters, no numbers or signs (the speech checker has to write it back exactly). A sentence is 3 to
 * 12 words with an end mark. The level of an item follows its length, the same lengths the games have always used.
 */
class PracticeRules
{
    /** @return array{ok: bool, text: ?string, level: ?int, message: string} */
    public static function word(string $raw): array
    {
        $word = trim($raw);

        if ($word === '') {
            return self::no('Type one word, then press Add.');
        }
        if (preg_match('/\s/', $word)) {
            return self::no('One word at a time. A whole sentence goes in the Sentences tab.');
        }
        if (! preg_match("/^[A-Za-z']+$/", $word)) {
            return self::no('Use letters only. Numbers and signs are not used in games, because the speech checker has to write the word back exactly.');
        }

        $letters = strlen(str_replace("'", '', $word));
        $min = (int) config('practice_material.min_letters');
        $max = (int) config('practice_material.max_letters');
        if ($letters < $min) {
            return self::no("Too short. Games use words of {$min} letters or more.");
        }
        if ($letters > $max) {
            return self::no('Too long for a game. Put longer words in a story activity.');
        }

        $text = strtolower($word);
        $level = self::wordLevel($text);
        $capital = preg_match('/^[A-Z]/', $word) ? ' It starts with a capital letter. Names are not used, so please check this is not a name.' : '';

        return ['ok' => true, 'text' => $text, 'level' => $level, 'message' => 'Goes in Level '.$level.', '.self::wordLevelLabel($level).'. It is saved in small letters.'.$capital];
    }

    /** @return array{ok: bool, text: ?string, level: ?int, message: string} */
    public static function sentence(string $raw): array
    {
        $sentence = trim(preg_replace('/\s+/', ' ', $raw) ?? '');

        if ($sentence === '') {
            return self::no('Type one sentence, then press Add.');
        }
        if (preg_match('/[0-9]/', $sentence)) {
            return self::no('Numbers are not used. Write the word out, or leave it out.');
        }
        if (! preg_match("/^[A-Za-z' ,.!?]+$/", $sentence)) {
            return self::no('Use letters and an end mark only.');
        }

        $count = count(preg_split("/[^A-Za-z']+/", $sentence, -1, PREG_SPLIT_NO_EMPTY) ?: []);
        $min = (int) config('practice_material.min_sentence_words');
        $max = (int) config('practice_material.max_sentence_words');
        if ($count < $min) {
            return self::no("Too short. A sentence needs at least {$min} words.");
        }
        if ($count > $max) {
            return self::no("Too long. Games use up to {$max} words. Use a story activity for longer text.");
        }

        $level = self::sentenceLevel($count);
        $text = ucfirst($sentence);
        if (! preg_match('/[.!?]$/', $text)) {
            $text .= '.';
        }

        return ['ok' => true, 'text' => $text, 'level' => $level, 'message' => "Goes in Level {$level}, {$count} words."];
    }

    /** The level a word of this many letters (apostrophes not counted) belongs to: 3 letters is 1, 4 is 2, longer is 3. */
    public static function wordLevel(string $word): int
    {
        $letters = strlen(str_replace("'", '', $word));
        foreach ((array) config('practice_material.word_level_letters') as $level => $upTo) {
            if ($letters <= (int) $upTo) {
                return (int) $level;
            }
        }

        return 3;
    }

    public static function sentenceLevel(int $words): int
    {
        foreach ((array) config('practice_material.sentence_level_words') as $level => $upTo) {
            if ($words <= (int) $upTo) {
                return (int) $level;
            }
        }

        return 3;
    }

    /** "3 letters", "4 letters", "5 letters or more": what a Teacher reads under a level of words. */
    public static function wordLevelLabel(int $level): string
    {
        $limits = (array) config('practice_material.word_level_letters');

        return match (true) {
            $level <= 1 => ($limits[1] ?? 3).' letters',
            $level === 2 => ($limits[2] ?? 4).' letters',
            default => (($limits[2] ?? 4) + 1).' letters or more',
        };
    }

    /** "3 or 4 words", "5 to 7 words", "8 to 12 words". */
    public static function sentenceLevelLabel(int $level): string
    {
        $min = (int) config('practice_material.min_sentence_words');
        $max = (int) config('practice_material.max_sentence_words');
        $limits = (array) config('practice_material.sentence_level_words');
        $first = (int) ($limits[1] ?? 4);
        $second = (int) ($limits[2] ?? 7);

        return match (true) {
            $level <= 1 => $min === $first - 1 ? "{$min} or {$first} words" : "{$min} to {$first} words",
            $level === 2 => ($first + 1).' to '.$second.' words',
            default => ($second + 1).' to '.$max.' words',
        };
    }

    /** What makes two sentences "the same": capitals, end marks and extra spaces do not count. */
    public static function sentenceKey(string $sentence): string
    {
        return trim(preg_replace('/\s+/', ' ', preg_replace("/[^a-z' ]+/", ' ', strtolower($sentence)) ?? '') ?? '');
    }

    /** @return array{ok: bool, text: ?string, level: ?int, message: string} */
    private static function no(string $message): array
    {
        return ['ok' => false, 'text' => null, 'level' => null, 'message' => $message];
    }
}
