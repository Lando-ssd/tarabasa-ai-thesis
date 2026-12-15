<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\ActivityAssignment;
use App\Models\Learner;
use App\Models\ReadingSession;
use App\Models\SchoolClass;
use App\Models\Teacher;
use App\Models\User;
use App\Services\DiagnosticBank;
use App\Support\ActivityPictures;
use App\Support\LearnerCode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Pictures on the reading screens. A story or sentences get one picture, which the teacher can change or remove; the child sees
 * it while listening and practising, never on the counted reading. Single words show pictures only after reading. The first
 * reading check never has a picture, and no picture means no empty box.
 */
class ReadingPictureTest extends TestCase
{
    use RefreshDatabase;

    private int $seq = 0;

    // ------------------------------------------------------------- the people

    private function teacher(string $status = 'Active'): array
    {
        $n = ++$this->seq;
        $user = User::create(['first_name' => 'Ana', 'last_name' => "Reyes{$n}", 'email' => "rp{$n}@example.com", 'password' => 'Passw0rd!', 'user_type' => 'Teacher']);
        $user->forceFill(['email_verified_at' => now()])->save();
        $teacher = Teacher::create(['user_id' => $user->id, 'school_name' => 'Rizal ES', 'employee_id' => "RP{$n}", 'status' => $status, 'free_generation_credits_remaining' => 2, 'grades_handled' => ['Grade 1']]);
        $class = SchoolClass::create(['teacher_id' => $teacher->id, 'name' => 'Sampaguita', 'grade_level' => 'Grade 1', 'section' => 'Sampaguita', 'school_year' => SchoolClass::currentSchoolYear()]);

        return [$user, $class, $teacher];
    }

    private function child(SchoolClass $class): Learner
    {
        $kid = Learner::create([
            'learner_code' => LearnerCode::generate(), 'class_id' => $class->id, 'first_name' => 'Ana', 'last_name' => 'Cruz', 'grade_level' => 'Grade 1',
            'pin' => '1234', 'avatar_id' => 'A', 'mastery_level' => 'Developing', 'points' => 0, 'streak' => 0, 'reading_rung' => 3,
        ]);

        // A finished first check, which the reading screens are behind.
        ReadingSession::create([
            'learner_id' => $kid->id, 'activity_id' => app(DiagnosticBank::class)->idsByRung()['letters'][0],
            'session_type' => 'Diagnostic', 'initiated_by' => 'Parent', 'accuracy_percent' => 80,
        ]);
        config(['services.reading_ai.url' => 'https://reading.test']);

        return $kid;
    }

    /** An approved activity of this teacher, given to the class. Made the way the generator's drafts are made. */
    private function activity(Teacher $teacher, SchoolClass $class, array $o = []): Activity
    {
        $activity = Activity::create($o + [
            'created_by_teacher_id' => $teacher->id, 'grade_level' => 'Grade 1', 'competency' => 'fluency', 'competency_label' => 'Reading Fluency',
            'activity_type' => 'sentence_reading', 'difficulty_tier' => 'Easy', 'title' => 'The Cat and the Dog', 'instructions' => 'Read.',
            'passage_text' => 'The cat sat on a mat. The dog ran.', 'reference_text' => 'The cat sat on a mat. The dog ran.', 'word_count' => 9, 'status' => 'Approved',
        ]);
        ActivityAssignment::create(['activity_id' => $activity->id, 'class_id' => $class->id, 'assigned_by_teacher_id' => $teacher->id]);

        return $activity;
    }

    private function bundle(Teacher $teacher, string $type, string $text, string $competency = 'fluency', string $title = 'A story'): Activity
    {
        return Activity::createManyFromBundle(
            ['levels' => ['easy' => [['title' => $title, 'instructions' => 'Read.', 'display_text' => $text]]]],
            ['created_by_teacher_id' => $teacher->id, 'grade_level' => 'Grade 1', 'competency' => $competency, 'competency_label' => 'Label', 'activity_type' => $type],
        )->first();
    }

    // ------------------------------------------------------------- which picture

    public function test_the_suggested_word_comes_from_the_title_first_then_the_most_used(): void
    {
        $this->assertSame('cat', ActivityPictures::suggest('The dog saw the cat. The dog ran.', 'The Cat and the Dog'));
        $this->assertSame('dog', ActivityPictures::suggest('The cat saw the dog. The dog ran.', 'My day'));
        $this->assertSame('hen', ActivityPictures::suggest('Two hens sit.', 'My day'), 'a plural finds its picture');
        $this->assertNull(ActivityPictures::suggest('I can see my mother.', 'Home'), '"can" is drawn as a tin can, so it is never used');
        $this->assertSame('hat', ActivityPictures::suggest('The red hat is on top.', 'The Red Hat'), 'a colour is only used when nothing else has a picture');
    }

    public function test_a_new_story_gets_a_picture_and_a_word_list_gets_them_after_reading(): void
    {
        [, , $teacher] = $this->teacher();

        $story = $this->bundle($teacher, 'sentence_reading', 'The dog ran to the log.')->fresh();
        $this->assertSame('dog', $story->picture);
        $this->assertFalse($story->word_pictures);

        $words = $this->bundle($teacher, 'word_reading', 'dog cat fish')->fresh();
        $this->assertNull($words->picture);
        $this->assertTrue($words->word_pictures);
    }

    public function test_reading_comprehension_and_unpictured_texts_get_no_picture(): void
    {
        [, , $teacher] = $this->teacher();

        $quiz = $this->bundle($teacher, 'reading_comprehension', 'The dog ran to the log.', 'reading_comprehension')->fresh();
        $this->assertNull($quiz->picture, 'a picture can give away an answer');
        $this->assertFalse($quiz->word_pictures);

        $plain = $this->bundle($teacher, 'sentence_reading', 'I love my mother.')->fresh();
        $this->assertNull($plain->picture);
    }

    // ------------------------------------------------------------- the child

    public function test_the_child_gets_the_picture_for_listening_and_practice_but_not_on_the_counted_reading(): void
    {
        [, $class, $teacher] = $this->teacher();
        $kid = $this->child($class);
        $activity = $this->activity($teacher, $class, ['picture' => 'dog']);

        $page = $this->actingAs($kid, 'learner')->get(route('learner.activity.show', $activity))->assertOk();
        $page->assertSee('images/sound-hunt/dog.svg', false)->assertSee('Mulberry Symbols');

        // Read for real: the picture is not sent at all.
        $this->actingAs($kid, 'learner')->get(route('learner.activity.show', [$activity, 'stage' => 'real']))
            ->assertOk()->assertDontSee('images/sound-hunt/dog.svg', false);
    }

    public function test_an_activity_without_a_picture_has_no_picture_box(): void
    {
        [, $class, $teacher] = $this->teacher();
        $kid = $this->child($class);
        $activity = $this->activity($teacher, $class);

        $this->actingAs($kid, 'learner')->get(route('learner.activity.show', $activity))->assertOk()->assertDontSee('class="act-pic"', false);
    }

    public function test_the_first_reading_check_never_has_a_picture(): void
    {
        [, $class] = $this->teacher();
        $kid = Learner::create([
            'learner_code' => LearnerCode::generate(), 'class_id' => $class->id, 'first_name' => 'Ben', 'last_name' => 'Cruz', 'grade_level' => 'Grade 1',
            'pin' => '1234', 'avatar_id' => 'A', 'mastery_level' => 'Beginning', 'points' => 0, 'streak' => 0,
        ]);
        app(DiagnosticBank::class)->idsByRung();

        $this->assertSame(0, Activity::whereNotNull('picture')->orWhere('word_pictures', true)->count());
        $this->actingAs($kid, 'learner')->get(route('learner.diagnostic.show'))->assertDontSee('class="act-pic"', false);
    }

    public function test_after_reading_single_words_the_pictured_words_show_their_picture(): void
    {
        [, $class, $teacher] = $this->teacher();
        $kid = $this->child($class);
        $words = $this->activity($teacher, $class, ['activity_type' => 'word_reading', 'word_pictures' => true, 'title' => 'Pet words', 'passage_text' => 'dog fish', 'reference_text' => 'dog fish', 'word_count' => 2]);
        Http::fake(['reading.test/*' => Http::response([
            'accuracy' => [
                'accuracy_score' => 100, 'spoken_word_count' => 2, 'substitutions' => 0, 'deletions' => 0, 'insertions' => 0,
                'word_feedback' => [['reference' => 'dog', 'spoken' => 'dog', 'status' => 'correct'], ['reference' => 'fish', 'spoken' => 'fish', 'status' => 'correct']],
            ],
            'speed' => ['wcpm' => 40], 'prosody' => ['prosody_score' => 50],
            'word_timestamps' => [['word' => 'dog', 'start' => 0, 'end' => 0.5, 'confidence' => 0.9], ['word' => 'fish', 'start' => 0.6, 'end' => 1.1, 'confidence' => 0.9]],
        ])]);

        $this->actingAs($kid, 'learner')->post(route('learner.activity.record', $words), ['audio' => UploadedFile::fake()->create('a.webm', 20, 'audio/webm')])
            ->assertOk()->assertSee('rv-tiles', false)->assertSee('images/sound-hunt/dog.svg', false);
    }

    // ------------------------------------------------------------- the teacher

    public function test_the_teacher_sees_the_picture_and_can_change_or_remove_it(): void
    {
        [$user, $class, $teacher] = $this->teacher();
        $activity = $this->activity($teacher, $class, ['picture' => 'dog', 'status' => 'Draft']);

        $this->actingAs($user)->get(route('teacher.activities.window', $activity))->assertOk()
            ->assertSee('Picture for the child')->assertSee('images/sound-hunt/dog.svg', false);
        $this->actingAs($user)->get(route('teacher.activities.index'))->assertOk()->assertSee('images/sound-hunt/dog.svg', false);

        $this->actingAs($user)->post(route('teacher.activities.picture', $activity), ['picture' => 'cat'])->assertSessionHasNoErrors();
        $this->assertSame('cat', $activity->fresh()->picture);

        $this->actingAs($user)->post(route('teacher.activities.picture', $activity), ['picture' => ''])->assertSessionHasNoErrors();
        $this->assertNull($activity->fresh()->picture);
    }

    public function test_only_a_picture_from_the_set_and_only_the_owner(): void
    {
        [$user, $class, $teacher] = $this->teacher();
        [$other] = $this->teacher();
        $activity = $this->activity($teacher, $class, ['picture' => 'dog']);

        $this->actingAs($user)->post(route('teacher.activities.picture', $activity), ['picture' => 'fly'])->assertSessionHasErrors('picture');   // no picture for it: it has two meanings
        $this->actingAs($user)->post(route('teacher.activities.picture', $activity), ['picture' => 'can'])->assertSessionHasErrors('picture');
        $this->actingAs($other)->post(route('teacher.activities.picture', $activity), ['picture' => 'cat'])->assertForbidden();
        $this->assertSame('dog', $activity->fresh()->picture);

        $activity->update(['status' => 'Rejected']);
        $this->actingAs($user)->post(route('teacher.activities.picture', $activity), ['picture' => 'cat'])->assertForbidden();
    }

    public function test_the_teacher_can_turn_off_pictures_after_single_words(): void
    {
        [$user, $class, $teacher] = $this->teacher();
        $words = $this->activity($teacher, $class, ['activity_type' => 'word_reading', 'word_pictures' => true, 'passage_text' => 'dog fish']);

        $this->actingAs($user)->post(route('teacher.activities.picture', $words), ['word_pictures' => '0'])->assertSessionHasNoErrors();

        $this->assertFalse($words->fresh()->word_pictures);
    }

    public function test_editing_the_text_so_the_word_is_gone_picks_a_new_picture_and_says_so(): void
    {
        [$user, $class, $teacher] = $this->teacher();
        $activity = $this->activity($teacher, $class, ['picture' => 'dog', 'status' => 'Draft']);

        $this->actingAs($user)->put(route('teacher.activities.update', $activity), ['title' => 'A hen', 'instructions' => 'Read.', 'passage_text' => 'The hen sat.'])
            ->assertSessionHas('status', fn (string $said) => str_contains($said, 'picture'));

        $this->assertSame('hen', $activity->fresh()->picture);

        // A picture the teacher chose that was never a word of the text stays.
        $chosen = $this->activity($teacher, $class, ['picture' => 'sun', 'status' => 'Draft']);
        $this->actingAs($user)->put(route('teacher.activities.update', $chosen), ['title' => 'A pig', 'instructions' => 'Read.', 'passage_text' => 'The hen sat.']);
        $this->assertSame('sun', $chosen->fresh()->picture);
    }
}
