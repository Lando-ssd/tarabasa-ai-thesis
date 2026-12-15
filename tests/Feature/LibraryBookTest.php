<?php

namespace Tests\Feature;

use App\Models\Learner;
use App\Models\ReadingSession;
use App\Services\DiagnosticBank;
use App\Support\LearnerCode;
use App\Support\Library;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** "Books for you" on the Bookshelf: short stories to read for fun, by grade, with nothing saved. */
class LibraryBookTest extends TestCase
{
    use RefreshDatabase;

    private function child(string $grade): Learner
    {
        $kid = Learner::create(['learner_code' => LearnerCode::generate(), 'first_name' => 'Lia', 'last_name' => 'Cruz', 'grade_level' => $grade,
            'pin' => '2759', 'avatar_id' => 'A', 'mastery_level' => 'Developing', 'reading_rung' => 3, 'points' => 10, 'streak' => 1]);
        ReadingSession::create(['learner_id' => $kid->id, 'activity_id' => app(DiagnosticBank::class)->idsByRung()['letters'][0],
            'session_type' => 'Diagnostic', 'initiated_by' => 'Parent', 'accuracy_percent' => 80]);
        $this->actingAs($kid, 'learner');

        return $kid;
    }

    public function test_every_story_is_short_plain_and_without_dashes_or_emoji(): void
    {
        $this->assertCount(6, config('library.books'));
        foreach (config('library.books') as $slug => $book) {
            $this->assertMatchesRegularExpression('/^[a-z-]+$/', $slug);
            $this->assertContains($book['grade'], [1, 2, 3]);
            $this->assertGreaterThanOrEqual(4, count($book['lines']));
            $this->assertDoesNotMatchRegularExpression('/[\x{2013}\x{2014}\x{1F300}-\x{1FAFF}]/u', $book['title'].implode(' ', $book['lines']));
        }
    }

    public function test_a_child_sees_their_grade_and_easier_stories_never_a_higher_one(): void
    {
        $kid = $this->child('Grade 2');
        $this->assertSame(['Grade 2', 'Grade 2', 'Grade 1', 'Grade 1'], array_column(Library::forLearner($kid), 'grade'));

        $this->get(route('learner.bookshelf.index'))->assertOk()->assertSee('Books for you')->assertSee('The Little Seed')->assertSee('The Red Hat')->assertDontSee('The Lost Notebook');
        $this->get(route('learner.library.show', 'the-little-seed'))->assertOk()->assertSee('Mia plants a little seed.')->assertSee('Read to me')->assertSee('Nothing is saved.');
        $this->get(route('learner.library.show', 'the-lost-notebook'))->assertNotFound();
        $this->get(route('learner.library.show', 'no-such-book'))->assertNotFound();
    }

    public function test_every_story_has_its_own_cover_on_the_shelf(): void
    {
        foreach (array_keys(config('library.books')) as $slug) {
            $this->assertFileExists(public_path("images/covers/{$slug}.svg"), "{$slug} has no cover");
        }

        $this->child('Grade 1');
        $this->get(route('learner.bookshelf.index'))->assertOk()->assertSee('images/covers/the-red-hat.svg', false)->assertSee('images/covers/the-pig-and-the-tub.svg', false);
        $this->get(route('learner.library.show', 'the-red-hat'))->assertOk()->assertSee('images/covers/the-red-hat.svg', false);
    }

    public function test_reading_a_story_saves_nothing_and_needs_a_sign_in(): void
    {
        $this->get(route('learner.library.show', 'the-red-hat'))->assertRedirect();

        $kid = $this->child('Grade 1');
        $before = ReadingSession::count();
        $this->get(route('learner.library.show', 'the-red-hat'))->assertOk();
        $this->assertSame($before, ReadingSession::count());
        $this->assertSame([10, 1], [$kid->fresh()->points, $kid->fresh()->streak]);
    }

    public function test_the_phone_gets_the_same_stories(): void
    {
        $kid = $this->child('Grade 3');
        auth('learner')->logout();
        $token = $kid->createToken('mobile')->plainTextToken;

        $this->withToken($token)->getJson('/api/learner/bookshelf')->assertOk()->assertJsonCount(6, 'library')->assertJsonPath('library.0.grade', 'Grade 3');
    }
}
