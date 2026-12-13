<?php

namespace App\Support;

/**
 * The picture for a word, when the app has the right one. The pictures are the Sound Hunt set (Mulberry Symbols,
 * CC BY-SA 4.0, public/images/sound-hunt/CREDITS.txt: keep the credit wherever they show).
 */
class WordPictures
{
    /** Words whose picture shows another meaning than the word a child usually reads ("can" is drawn as a tin can). */
    private const WRONG_SENSE = ['can'];

    public static function url(string $word, bool $forApp = false): ?string
    {
        $word = strtolower(trim($word));

        if (! preg_match('/^[a-z]{2,20}$/', $word) || in_array($word, self::WRONG_SENSE, true)) {
            return null;
        }

        if (! is_file(public_path("images/sound-hunt/{$word}.svg"))) {
            return null;
        }

        // The phone asks through the API address (every picture in the set is a Sound Hunt word, so that route serves it).
        return $forApp ? url("api/pictures/sound-hunt/{$word}") : asset("images/sound-hunt/{$word}.svg");
    }
}
