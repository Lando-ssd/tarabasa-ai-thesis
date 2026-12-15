<?php

namespace Tests\Feature;

use App\Support\ActivityPictures;
use App\Support\Library;
use App\Support\WordPictures;
use Tests\TestCase;

/**
 * The built-in picture set (Mulberry Symbols, public/images/sound-hunt): about 500 words, each a drawing a Grade 1 to 3 child can
 * name, kept free of words with two meanings. These tests guard the set itself (the credit, the files, the left-out words) and the
 * written rules that pick a picture from a text.
 */
class PictureWordsTest extends TestCase
{
    private function folder(): string
    {
        return public_path('images/sound-hunt');
    }

    /** @return array<string, string> word => source file, as the credit file lists them */
    private function credits(): array
    {
        $listed = [];
        foreach (file($this->folder().'/CREDITS.txt', FILE_IGNORE_NEW_LINES) as $line) {
            if (preg_match('/^([a-z]+)\.svg = (\S+\.svg)$/', $line, $m)) {
                $listed[$m[1]] = $m[2];
            }
        }

        return $listed;
    }

    public function test_every_picture_has_a_line_in_the_credit_file_and_every_line_has_a_picture(): void
    {
        $files = array_map(fn ($f) => basename($f, '.svg'), glob($this->folder().'/*.svg'));
        $listed = array_keys($this->credits());

        $this->assertSame([], array_values(array_diff($files, $listed)), 'a picture with no credit line');
        $this->assertSame([], array_values(array_diff($listed, $files)), 'a credit line with no picture');
        $this->assertGreaterThan(450, count($files));
    }

    public function test_a_picture_is_a_plain_drawing_with_no_script_and_no_link(): void
    {
        foreach (glob($this->folder().'/*.svg') as $file) {
            $svg = file_get_contents($file);
            $this->assertStringStartsWith('<', ltrim($svg), basename($file));
            $this->assertDoesNotMatchRegularExpression('/<script|<foreignObject|\son[a-z]+\s*=|href\s*=\s*["\']https?:/i', $svg, basename($file));
        }
    }

    public function test_words_with_two_meanings_and_first_names_have_no_picture(): void
    {
        $left = config('picture_words.left_out');
        $this->assertContains('fly', $left);

        foreach ($left as $word) {
            $this->assertFileDoesNotExist($this->folder()."/{$word}.svg", $word);
            $this->assertNull(WordPictures::url($word), $word);
        }
    }

    public function test_every_weak_word_has_a_picture_so_the_list_stays_in_step_with_the_set(): void
    {
        foreach (ActivityPictures::weak() as $word) {
            $this->assertFileExists($this->folder()."/{$word}.svg", $word);
        }
        $this->assertContains('red', ActivityPictures::weak());
        $this->assertContains('run', ActivityPictures::weak());
        $this->assertContains('twelve', ActivityPictures::weak());
        $this->assertNotContains('cat', ActivityPictures::weak());
        $this->assertNotContains('orange', ActivityPictures::weak());
    }

    // ------------------------------------------------------------------------------------------- a written word finds its picture

    public function test_plurals_find_their_picture(): void
    {
        foreach ([
            'cows' => 'cow', 'Hens' => 'hen', 'peaches' => 'peach', 'tomatoes' => 'tomato', 'buses' => 'bus', 'berries' => 'berry',
            'wolves' => 'wolf', 'knives' => 'knife', 'horses' => 'horse', 'peas' => 'pea', 'mice' => 'mice',
        ] as $written => $picture) {
            $this->assertSame($picture, ActivityPictures::wordFor($written), $written);
        }
    }

    public function test_a_word_that_only_looks_like_a_plural_finds_nothing(): void
    {
        foreach (['does', 'was', 'his', 'yes', 'this', 'goes', 'has', 'is', 'us', 'always', 'the', 'because'] as $written) {
            $this->assertNull(ActivityPictures::wordFor($written), $written);
        }
    }

    public function test_the_picture_a_story_is_given_is_a_thing_not_an_action_a_colour_or_a_number(): void
    {
        // Title words win first, but only the strong ones; run, red and three are weak.
        $this->assertSame('cat', ActivityPictures::suggest('The red cat can run and run. Run, run, run.', 'Run Red Run'));
        $this->assertSame('school', ActivityPictures::suggest('We walk to school. We walk and walk.', 'A Walk to School'));
        // With nothing else to show, a weak word is still better than no picture.
        $this->assertSame('run', ActivityPictures::suggest('We can run.'));
        $this->assertSame('red', ActivityPictures::suggest('It is red.'));
    }

    public function test_every_bookshelf_story_now_has_a_picture_word_of_its_own(): void
    {
        foreach (config('library.books') as $slug => $book) {
            $picture = ActivityPictures::suggest(implode(' ', $book['lines']), $book['title']);
            $this->assertNotNull($picture, $slug);
            $this->assertNotNull(ActivityPictures::url($picture), $slug);
        }
        $this->assertSame('notebook', ActivityPictures::suggest(implode(' ', config('library.books.the-lost-notebook.lines')), 'The Lost Notebook'));
        $this->assertNotEmpty(Library::cover('the-red-hat'));
    }

    // ------------------------------------------------------------------------------------------- the phone asks for the same files

    public function test_the_phone_is_served_any_word_of_the_set(): void
    {
        foreach (['elephant', 'apple', 'teacher', 'run', 'cat'] as $word) {
            $this->get("/api/pictures/sound-hunt/{$word}")->assertOk()->assertHeader('Content-Type', 'image/svg+xml');
        }
    }

    public function test_the_phone_gets_nothing_for_a_word_with_no_picture(): void
    {
        foreach (['fly', 'zzzz', 'the', 'rose'] as $word) {
            $this->get("/api/pictures/sound-hunt/{$word}")->assertNotFound();
        }
    }

    public function test_sound_hunt_still_shows_the_tin_can_even_though_the_word_can_has_no_picture_elsewhere(): void
    {
        $this->get('/api/pictures/sound-hunt/can')->assertOk();
        $this->assertNull(WordPictures::url('can'));
    }

    public function test_the_teachers_chooser_lists_the_whole_set(): void
    {
        $options = ActivityPictures::options();

        $this->assertArrayHasKey('elephant', $options);
        $this->assertArrayHasKey('cat', $options);
        $this->assertArrayNotHasKey('fly', $options);
        $this->assertArrayNotHasKey('can', $options);
        $this->assertGreaterThan(450, count($options));
    }
}
