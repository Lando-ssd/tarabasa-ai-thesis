<?php

namespace App\Support;

use App\Models\Learner;

/** The short stories of "Books for you" (config/library.php), the same for the website and the phone app. Free reading: nothing is saved. */
class Library
{
    /**
     * The stories this child is shown: their own grade first, then easier ones. Never a higher grade.
     *
     * @return list<array{slug: string, grade: string, title: string, lines: list<string>}>
     */
    public static function forLearner(Learner $learner): array
    {
        $grade = max(1, min(3, (int) substr((string) $learner->grade_level, 6)));

        return collect(config('library.books'))
            ->filter(fn (array $book) => $book['grade'] <= $grade)
            ->map(fn (array $book, string $slug) => ['slug' => $slug, 'grade' => 'Grade '.$book['grade'], 'title' => $book['title'], 'lines' => $book['lines']])
            ->sortByDesc('grade')
            ->values()
            ->all();
    }

    /** The picture on a story's cover (public/images/covers, drawn for TaraBasa), or null when a story has none. */
    public static function cover(string $slug, bool $forApp = false): ?string
    {
        if (! is_file(public_path("images/covers/{$slug}.svg"))) {
            return null;
        }

        // The phone asks through the API address, which answers its browser preview too.
        return $forApp ? url("api/pictures/covers/{$slug}") : asset("images/covers/{$slug}.svg");
    }

    /** One of this child's stories, or null. */
    public static function find(Learner $learner, string $slug): ?array
    {
        return collect(self::forLearner($learner))->firstWhere('slug', $slug);
    }
}
