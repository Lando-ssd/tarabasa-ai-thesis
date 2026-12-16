<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\ActivityAssignment;
use App\Models\ActivityPhoto;
use App\Models\ConsentRecord;
use App\Models\Learner;
use App\Models\ParentAccount;
use App\Models\ReadingSession;
use App\Models\SchoolClass;
use App\Models\Teacher;
use App\Models\User;
use App\Services\DataErasureService;
use App\Services\DiagnosticBank;
use App\Support\LearnerCode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

/**
 * A teacher's own photo or drawing on a story (the panel's picture advice, step B, approved 2026-12-16). The rules: a real
 * JPG, PNG or WebP at least 300 pixels on its short side and at most 3 MB as sent, saved again at 640 pixels; the box that
 * says the teacher may use it is recorded; a story only; never on a shared activity; private (the teacher, the children it
 * reaches and their parents, nobody else); and choosing a symbol, or no picture, removes it for good.
 *
 * Needs PHP's image library (GD). The live server has it; on a Windows computer turn on `extension=gd` in php.ini.
 */
class ActivityPhotoTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Teacher $teacher;

    private SchoolClass $class;

    private Learner $kid;

    protected function setUp(): void
    {
        parent::setUp();

        if (! extension_loaded('gd')) {
            $this->markTestSkipped('PHP needs the gd extension for these tests: run php -d extension=gd vendor/bin/phpunit');
        }

        $this->user = User::create(['first_name' => 'Ana', 'last_name' => 'Reyes', 'email' => 'ap@example.com', 'password' => 'Passw0rd!', 'user_type' => 'Teacher']);
        $this->teacher = Teacher::create(['user_id' => $this->user->id, 'school_name' => 'Rizal ES', 'employee_id' => 'AP1', 'status' => 'Active', 'grades_handled' => ['Grade 1']]);
        $this->class = SchoolClass::create(['teacher_id' => $this->teacher->id, 'name' => 'Sampaguita', 'grade_level' => 'Grade 1', 'section' => 'Sampaguita', 'school_year' => SchoolClass::currentSchoolYear()]);
        $this->kid = $this->learner('Ana', $this->class->id);
    }

    private function learner(string $name, ?int $classId): Learner
    {
        $kid = Learner::create([
            'learner_code' => LearnerCode::generate(), 'class_id' => $classId, 'first_name' => $name, 'last_name' => 'Cruz', 'grade_level' => 'Grade 1',
            'pin' => '1234', 'avatar_id' => 'A', 'mastery_level' => 'Developing', 'points' => 0, 'streak' => 0, 'reading_rung' => 3,
        ]);
        ReadingSession::create([
            'learner_id' => $kid->id, 'activity_id' => app(DiagnosticBank::class)->idsByRung()['letters'][0],
            'session_type' => 'Diagnostic', 'initiated_by' => 'Parent', 'accuracy_percent' => 80,
        ]);

        return $kid;
    }

    private function story(array $o = [], bool $assign = true): Activity
    {
        $activity = Activity::create($o + [
            'created_by_teacher_id' => $this->teacher->id, 'grade_level' => 'Grade 1', 'competency' => 'fluency', 'competency_label' => 'Reading Fluency',
            'activity_type' => 'sentence_reading', 'difficulty_tier' => 'Easy', 'title' => 'Our Garden', 'instructions' => 'Read.',
            'passage_text' => 'We water the plants.', 'reference_text' => 'We water the plants.', 'word_count' => 4, 'status' => 'Approved',
        ]);
        if ($assign) {
            ActivityAssignment::create(['activity_id' => $activity->id, 'class_id' => $this->class->id, 'assigned_by_teacher_id' => $this->teacher->id]);
        }

        return $activity;
    }

    private function picture(int $w = 800, int $h = 600, string $format = 'jpeg', string $name = 'garden.jpg'): UploadedFile
    {
        $image = imagecreatetruecolor($w, $h);
        imagefilledrectangle($image, 0, 0, (int) ($w / 2), $h, imagecolorallocate($image, 20, 140, 60));
        ob_start();
        match ($format) {
            'jpeg' => imagejpeg($image, null, 90),
            'png' => imagepng($image),
            'gif' => imagegif($image),
        };

        return UploadedFile::fake()->createWithContent($name, (string) ob_get_clean());
    }

    private function send(Activity $activity, ?UploadedFile $file = null, array $more = ['confirm' => '1'])
    {
        return $this->actingAs($this->user)
            ->from(route('teacher.activities.index'))
            ->post(route('teacher.activities.photo', $activity), ['photo' => $file ?? $this->picture()] + $more);
    }

    /** In a test one application answers every request, so the last person's sign in is remembered unless it is dropped. */
    private function signOut(): void
    {
        auth()->logout();
        $this->app['auth']->forgetGuards();
    }

    private function storedSize(Activity $activity): array
    {
        $photo = ActivityPhoto::where('activity_id', $activity->id)->firstOrFail();
        [$w, $h] = getimagesizefromstring((string) base64_decode($photo->data));

        return [$photo->mime, $w, $h];
    }

    public function test_a_picture_is_saved_again_small_takes_the_symbols_place_and_the_agreement_is_recorded(): void
    {
        $story = $this->story(['picture' => 'sun']);

        $this->send($story, $this->picture(1600, 1200))->assertRedirect(route('teacher.activities.index'))->assertSessionHasNoErrors();

        $story->refresh();
        $this->assertNull($story->picture);
        $this->assertNotNull($story->photo_version);
        $this->assertSame(['image/jpeg', 640, 480], $this->storedSize($story));

        $record = ConsentRecord::where('user_id', $this->user->id)->where('kind', 'activity_picture')->sole();
        $this->assertSame((string) config('legal.version'), $record->policy_version);
    }

    public function test_a_drawing_saved_as_png_is_kept_too(): void
    {
        $story = $this->story();

        $this->send($story, $this->picture(500, 500, 'png', 'drawing.png'))->assertSessionHasNoErrors();

        $this->assertSame(['image/jpeg', 500, 500], $this->storedSize($story));
    }

    public function test_files_that_are_not_allowed_are_refused_in_plain_words(): void
    {
        $story = $this->story();

        $this->send($story, $this->picture(), [])->assertSessionHasErrors('confirm');
        $this->send($story, $this->picture(200, 200))->assertSessionHasErrors('photo');
        $this->send($story, $this->picture(600, 600, 'gif', 'hen.gif'))->assertSessionHasErrors('photo');
        $this->send($story, UploadedFile::fake()->createWithContent('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"></svg>'))->assertSessionHasErrors('photo');
        $this->send($story, UploadedFile::fake()->createWithContent('notes.jpg', 'not a picture'))->assertSessionHasErrors('photo');
        $this->send($story, UploadedFile::fake()->create('huge.jpg', 3073, 'image/jpeg'))->assertSessionHasErrors('photo');
        config(['activity_photos.max_pixels' => 100_000]);
        $this->send($story, $this->picture(800, 600))->assertSessionHasErrors('photo');

        $this->assertSame(0, ActivityPhoto::count());
        $this->assertNull($story->fresh()->photo_version);
    }

    public function test_only_a_story_of_the_teachers_own_that_is_not_shared_or_rejected_takes_a_picture(): void
    {
        $words = $this->story(['activity_type' => 'word_reading', 'passage_text' => 'dog sun']);
        $this->send($words)->assertSessionHasErrors('photo');

        $shared = $this->story(['shared_to_repository' => true]);
        $this->send($shared)->assertSessionHasErrors('photo');

        $rejected = $this->story(['status' => 'Rejected']);
        $this->send($rejected)->assertForbidden();

        $other = User::create(['first_name' => 'Ben', 'last_name' => 'Cruz', 'email' => 'ap2@example.com', 'password' => 'Passw0rd!', 'user_type' => 'Teacher']);
        Teacher::create(['user_id' => $other->id, 'school_name' => 'X', 'employee_id' => 'AP2', 'status' => 'Active', 'grades_handled' => ['Grade 1']]);
        $this->actingAs($other)->post(route('teacher.activities.photo', $this->story()), ['photo' => $this->picture(), 'confirm' => '1'])->assertForbidden();

        $this->assertSame(0, ActivityPhoto::count());
    }

    public function test_a_teacher_keeps_only_so_many_and_changing_one_does_not_count_twice(): void
    {
        config(['activity_photos.per_teacher' => 2]);
        [$a, $b, $c] = [$this->story(), $this->story(), $this->story()];

        $this->send($a)->assertSessionHasNoErrors();
        $this->send($b)->assertSessionHasNoErrors();
        $this->send($c)->assertSessionHasErrors('photo');
        $this->send($a, $this->picture(400, 400))->assertSessionHasNoErrors();

        $this->assertSame(2, ActivityPhoto::count());
        $this->assertSame(['image/jpeg', 400, 400], $this->storedSize($a));
    }

    public function test_choosing_a_symbol_or_no_picture_removes_the_own_picture_for_good(): void
    {
        foreach (['sun', ''] as $choice) {
            $story = $this->story();
            $this->send($story)->assertSessionHasNoErrors();

            $this->actingAs($this->user)->post(route('teacher.activities.picture', $story), ['picture' => $choice])->assertSessionHasNoErrors();

            $this->assertNull($story->fresh()->photo_version);
            $this->assertSame(0, ActivityPhoto::where('activity_id', $story->id)->count());
        }
    }

    public function test_an_activity_with_an_own_picture_cannot_be_shared_until_it_has_a_symbol(): void
    {
        $story = $this->story();
        $this->send($story)->assertSessionHasNoErrors();

        $this->actingAs($this->user)->from(route('teacher.activities.index'))
            ->post(route('teacher.activities.share', $story), ['price_type' => 'Free'])->assertSessionHasErrors('share');
        $this->assertFalse((bool) $story->fresh()->shared_to_repository);

        $this->post(route('teacher.activities.picture', $story), ['picture' => 'sun']);
        $this->post(route('teacher.activities.share', $story), ['price_type' => 'Free'])->assertSessionHasNoErrors();
        $this->assertTrue((bool) $story->fresh()->shared_to_repository);
    }

    public function test_only_the_teacher_the_children_it_reaches_and_their_parents_can_open_it(): void
    {
        $story = $this->story();
        $this->send($story)->assertSessionHasNoErrors();
        $url = route('photos.activity', $story);

        $this->actingAs($this->user)->get($url)->assertOk()->assertHeader('Content-Type', 'image/jpeg');

        $stranger = $this->learner('Ben', null);
        $parentUser = User::create(['first_name' => 'Pat', 'last_name' => 'Cruz', 'email' => 'apm@example.com', 'password' => 'Passw0rd!', 'user_type' => 'Parent']);
        ParentAccount::create(['user_id' => $parentUser->id])->learners()->attach($this->kid->id, ['relationship' => 'Mother']);
        $otherParentUser = User::create(['first_name' => 'Lia', 'last_name' => 'Cruz', 'email' => 'apn@example.com', 'password' => 'Passw0rd!', 'user_type' => 'Parent']);
        ParentAccount::create(['user_id' => $otherParentUser->id]);
        $admin = User::create(['first_name' => 'Ad', 'last_name' => 'Min', 'email' => 'apa@example.com', 'password' => 'Passw0rd!', 'user_type' => 'Admin']);
        $otherTeacher = User::create(['first_name' => 'Ben', 'last_name' => 'Cruz', 'email' => 'ap3@example.com', 'password' => 'Passw0rd!', 'user_type' => 'Teacher']);
        Teacher::create(['user_id' => $otherTeacher->id, 'school_name' => 'X', 'employee_id' => 'AP3', 'status' => 'Active', 'grades_handled' => ['Grade 1']]);

        $this->signOut();
        $this->get($url)->assertNotFound();
        foreach ([[$parentUser, 'web', 200], [$otherParentUser, 'web', 404], [$admin, 'web', 404], [$otherTeacher, 'web', 404], [$this->kid, 'learner', 200], [$stranger, 'learner', 404]] as [$who, $guard, $status]) {
            $this->signOut();
            $this->actingAs($who, $guard)->get($url)->assertStatus($status);
        }
    }

    public function test_the_phone_opens_it_with_its_own_token_and_a_finished_book_keeps_it(): void
    {
        $story = $this->story();
        $this->send($story)->assertSessionHasNoErrors();
        $this->signOut();
        $url = "/api/photos/activity/{$story->id}";

        $this->getJson($url)->assertNotFound();
        $token = $this->kid->createToken('phone')->plainTextToken;
        $this->withToken($token)->get($url)->assertOk()->assertHeader('Content-Type', 'image/jpeg');

        // The assignment is taken back: a child who already read it keeps it on the Bookshelf.
        ActivityAssignment::query()->delete();
        $this->withToken($token)->get($url)->assertNotFound();
        ReadingSession::create(['learner_id' => $this->kid->id, 'activity_id' => $story->id, 'session_type' => 'Practice', 'initiated_by' => 'Teacher', 'accuracy_percent' => 90]);
        $this->withToken($token)->get($url)->assertOk();
    }

    public function test_the_child_sees_it_while_listening_and_on_the_bookshelf_never_on_the_counted_reading(): void
    {
        $story = $this->story();
        $this->send($story)->assertSessionHasNoErrors();
        $story->refresh();
        $this->signOut();
        $path = "/api/photos/activity/{$story->id}?v={$story->photo_version}";
        $token = $this->kid->createToken('phone')->plainTextToken;

        $this->withToken($token)->getJson("/api/learner/activities/{$story->id}")->assertOk()
            ->assertJsonPath('photo', $path)->assertJsonPath('picture', null);
        $this->withToken($token)->getJson("/api/learner/activities/{$story->id}?stage=real")->assertOk()->assertJsonPath('photo', null);

        $src = route('photos.activity', ['activity' => $story->id, 'v' => $story->photo_version]);
        $this->actingAs($this->kid, 'learner')->get(route('learner.activity.show', $story))->assertOk()
            ->assertSee($src, false)
            ->assertDontSee('Pictures: Mulberry Symbols');

        ReadingSession::create(['learner_id' => $this->kid->id, 'activity_id' => $story->id, 'session_type' => 'Practice', 'initiated_by' => 'Teacher', 'accuracy_percent' => 90]);
        $this->actingAs($this->kid, 'learner')->get(route('learner.bookshelf.index'))->assertOk()->assertSee($src, false);
        $this->withToken($token)->getJson('/api/learner/bookshelf')->assertOk()->assertJsonPath('books.0.photo', $path);
    }

    public function test_a_shared_activity_never_shows_an_own_picture_to_a_child(): void
    {
        $story = $this->story();
        $this->send($story)->assertSessionHasNoErrors();
        // The app refuses this combination; if it ever happened anyway, the child screens and the private address still hold.
        Activity::whereKey($story->id)->update(['shared_to_repository' => true]);
        $this->signOut();
        $token = $this->kid->createToken('phone')->plainTextToken;

        $this->withToken($token)->getJson("/api/learner/activities/{$story->id}")->assertOk()->assertJsonPath('photo', null);
        $this->withToken($token)->get("/api/photos/activity/{$story->id}")->assertNotFound();
    }

    public function test_the_teachers_window_and_phone_screen_show_it(): void
    {
        $story = $this->story();
        $this->actingAs($this->user)->get(route('teacher.activities.window', $story))->assertOk()
            ->assertSee('My own picture')->assertSee('This picture is mine, or I may use it in class.');

        $this->send($story)->assertSessionHasNoErrors();
        $this->actingAs($this->user)->get(route('teacher.activities.window', $story))->assertOk()
            ->assertSee(route('photos.activity', ['activity' => $story->id, 'v' => $story->fresh()->photo_version]), false)
            ->assertSee('Only your class sees it.');

        $this->signOut();
        $token = $this->user->createToken('phone')->plainTextToken;
        $this->withToken($token)->getJson("/api/teacher/activities/{$story->id}")->assertOk()
            ->assertJsonPath('picture.own.allowed', true)
            ->assertJsonPath('picture.own.used', 1)
            ->assertJsonPath('picture.own.photo', "/api/photos/activity/{$story->id}?v={$story->fresh()->photo_version}");
    }

    public function test_the_phone_app_sends_one_the_same_way(): void
    {
        $story = $this->story();
        $token = $this->user->createToken('phone')->plainTextToken;

        $this->withToken($token)->postJson("/api/teacher/activities/{$story->id}/photo", ['photo' => $this->picture()])
            ->assertJsonValidationErrors('confirm');
        $this->withToken($token)->post("/api/teacher/activities/{$story->id}/photo", ['photo' => $this->picture(), 'confirm' => '1'], ['Accept' => 'application/json'])
            ->assertOk()->assertJsonPath('picture.own.used', 1);

        $this->assertSame('app', ConsentRecord::where('kind', 'activity_picture')->sole()->channel);
    }

    public function test_erasing_the_teacher_erases_their_pictures(): void
    {
        $story = $this->story();
        $this->send($story)->assertSessionHasNoErrors();
        $admin = User::create(['first_name' => 'Ad', 'last_name' => 'Min', 'email' => 'apa@example.com', 'password' => 'Passw0rd!', 'user_type' => 'Admin']);

        app(DataErasureService::class)->deleteByAdmin($admin, $this->user->fresh(), 'written request', null);

        $this->assertSame(0, ActivityPhoto::count());
        $this->assertNull($story->fresh()->photo_version);
    }
}
