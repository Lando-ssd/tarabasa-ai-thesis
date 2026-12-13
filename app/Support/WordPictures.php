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

    public static function url(string $word): ?string
    {
        $word = strtolower(trim($word));

        if (! preg_match('/^[a-z]{2,20}$/', $word) || in_array($word, self::WRONG_SENSE, true)) {
            return null;
        }

        return is_file(public_path("images/sound-hunt/{$word}.svg")) ? asset("images/sound-hunt/{$word}.svg") : null;
    }
}
