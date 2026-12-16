<?php

namespace App\Support;

use App\Models\Activity;

/**
 * Pictures on the reading screens. Written rules, no AI: a picture is found by matching a word of the text with a picture's
 * name (the set in public/images/sound-hunt, see App\Support\WordPictures).
 *
 * - A story or sentences: ONE picture, which the teacher sees and can change or remove. The child sees it while listening and
 *   practising, never on the counted reading.
 * - Single words: no picture while reading; after reading, the words that have one show it.
 * - Reading comprehension: none unless the teacher adds one, because a picture can give away an answer.
 * - The first reading check never has pictures (it is not made through here).
 */
class ActivityPictures
{
    public const STORY_TYPES = ['sentence_reading', 'passage_reading', 'timed_reading', 'repeated_reading'];

    public const WORD_TYPES = ['word_reading', 'sight_word_reading', 'phonics_reading'];

    /**
     * Colours, numbers and actions say little about a story, so they are picked only when no other word has a picture
     * (config/picture_words.php).
     *
     * @return list<string>
     */
    public static function weak(): array
    {
        return array_merge(...array_values(config('picture_words.weak')));
    }

    /** @return array<string, string> every picture a teacher can choose, word => address */
    public static function options(bool $forApp = false): array
    {
        $options = [];
        foreach (glob(public_path('images/sound-hunt/*.svg')) ?: [] as $file) {
            $word = basename($file, '.svg');
            if ($url = WordPictures::url($word, $forApp)) {
                $options[$word] = $url;
            }
        }
        ksort($options);

        return $options;
    }

    /** Whether this kind of activity has one picture (a story or sentences, and reading comprehension when the teacher adds one). */
    public static function takesStoryPicture(Activity $activity): bool
    {
        return in_array($activity->activity_type, self::STORY_TYPES, true) || $activity->activity_type === 'reading_comprehension';
    }

    /**
     * The website address of the teacher's own picture for a child's screen (App\Services\ActivityPhotos), or null. A shared
     * activity never shows one, even if a row said otherwise.
     */
    public static function ownPhotoUrl(Activity $activity): ?string
    {
        if ($activity->photo_version === null || $activity->shared_to_repository) {
            return null;
        }

        return route('photos.activity', ['activity' => $activity->id, 'v' => $activity->photo_version]);
    }

    /** The same picture for the phone app: a path, so the app asks the server it already talks to (with its sign in token). */
    public static function ownPhotoPath(Activity $activity): ?string
    {
        return self::ownPhotoUrl($activity) === null ? null : "/api/photos/activity/{$activity->id}?v={$activity->photo_version}";
    }

    public static function url(?string $word, bool $forApp = false): ?string
    {
        return $word === null ? null : WordPictures::url($word, $forApp);
    }

    /** The picture word for one written word ("Hens" is "hen", "peaches" is "peach", "wolves" is "wolf"), or null. */
    public static function wordFor(string $written): ?string
    {
        $word = strtolower(trim(preg_replace('/[^A-Za-z]/', '', $written)));

        foreach (self::singulars($word) as $stem) {
            if (WordPictures::url($stem)) {
                return $stem;
            }
        }

        return null;
    }

    /**
     * The word itself first, then what it would be if it were a plural. Only a stem that has a drawing counts, so a word that merely
     * ends in s (does, was, his) finds nothing.
     *
     * @return list<string>
     */
    private static function singulars(string $word): array
    {
        $stems = [$word];

        if (str_ends_with($word, 'ies')) {
            $stems[] = substr($word, 0, -3).'y';
        }
        if (str_ends_with($word, 'ves')) {
            $stems[] = substr($word, 0, -3).'f';
            $stems[] = substr($word, 0, -3).'fe';
        }
        if (str_ends_with($word, 'es')) {
            $stems[] = substr($word, 0, -2);
        }
        if (str_ends_with($word, 's')) {
            $stems[] = substr($word, 0, -1);
        }

        return $stems;
    }

    /** @return array<string, int> the pictured words of a text, in order of first use, with how often each appears */
    public static function wordsIn(string $text): array
    {
        preg_match_all('/[A-Za-z]+/', $text, $found);

        $words = [];
        foreach ($found[0] as $written) {
            if ($word = self::wordFor($written)) {
                $words[$word] = ($words[$word] ?? 0) + 1;
            }
        }

        return $words;
    }

    /** The one picture to suggest: a word of the title first, then the most used word of the text. */
    public static function suggest(string $text, string $title = ''): ?string
    {
        $words = self::wordsIn($text);
        $strong = array_diff_key($words, array_flip(self::weak()));
        $words = $strong === [] ? $words : $strong;

        foreach (array_keys(self::wordsIn($title)) as $inTitle) {
            if (isset($words[$inTitle])) {
                return $inTitle;
            }
        }

        // Stable sort: words used equally often keep the order they first appeared in.
        arsort($words);

        return array_key_first($words);
    }

    /** @return array{picture: ?string, word_pictures: bool} what a new activity starts with */
    public static function defaultsFor(string $type, string $competency, string $title, string $text): array
    {
        $comprehension = $type === 'reading_comprehension' || $competency === 'reading_comprehension';

        return [
            'picture' => ! $comprehension && in_array($type, self::STORY_TYPES, true) ? self::suggest($text, $title) : null,
            'word_pictures' => ! $comprehension && in_array($type, self::WORD_TYPES, true),
        ];
    }

    /**
     * The pictures for a scored list of single words: position in the breakdown => address. Empty when this activity shows none.
     *
     * @param  list<array{text: string}>  $breakdown
     * @return array<int, string>
     */
    public static function forWordCards(Activity $activity, array $breakdown, bool $forApp = false): array
    {
        if (! $activity->word_pictures) {
            return [];
        }

        $pictures = [];
        foreach (array_values($breakdown) as $i => $row) {
            if ($word = self::wordFor((string) ($row['text'] ?? ''))) {
                $pictures[$i] = self::url($word, $forApp);
            }
        }

        return $pictures;
    }
}
