<?php

namespace Tests\Feature;

use App\Models\ActivityAssignment;
use App\Models\Learner;
use App\Models\OpenRepositoryListing;
use App\Models\ReadingSession;
use App\Models\SchoolClass;
use App\Models\Teacher;
use App\Models\User;
use App\Services\ReadingProgression;
use App\Services\TeacherAlerts;
use App\Services\TestDataService;
use App\Support\ActivityFit;
use App\Support\ClassLevel;
use App\Support\ReadingLevel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** The made-up data for rehearsals and the demo (php artisan testdata): it obeys the app's own rules and touches nothing else. */
class TestDataTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'Rehearsal-Only-123';

    private const PIN = '2759';

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake(['*' => Http::response([], 503)]); // the recommendation service is another server: never called from tests
    }

    private function load(): void
    {
        $this->assertTrue(app(TestDataService::class)->load(self::PASSWORD, self::PIN));
    }

    private function named(string $first): Learner
    {
        return Learner::where('first_name', $first)->firstOrFail();
    }

    public function test_it_loads_teachers_classes_parents_children_and_sample_readings(): void
    {
        $this->load();

        $this->assertSame(3, Teacher::count());
        $this->assertSame(1, Teacher::where('status', 'Pending')->count());
        $this->assertSame(5, SchoolClass::count());
        $this->assertSame(20, User::count(), '3 teachers and 17 parents');
        $this->assertSame(33, Learner::count());
        $this->assertSame(3, Learner::whereNull('class_id')->count(), 'the three waiting for a live step');
        $this->assertSame(1, Learner::whereNull('reading_rung')->count(), 'one child has no first check yet');
        $this->assertGreaterThan(40, ReadingSession::where('session_type', 'Practice')->count());
        $this->assertSame(2, OpenRepositoryListing::where('price_type', 'Paid')->count());

        $this->assertTrue(Hash::check(self::PIN, $this->named('Nathaniel')->pin));
        $this->assertTrue(Hash::check(self::PASSWORD, User::where('email', 'tbtest.maria.santos@example.com')->value('password')));
        $this->assertNotNull(User::where('email', 'tbtest.rosario.mendoza@example.com')->value('email_verified_at'));
    }

    public function test_no_class_mixes_non_readers_with_readers_and_every_child_fits_the_rules(): void
    {
        $this->load();

        foreach (SchoolClass::with(['learners.readingSessions', 'teacher'])->get() as $class) {
            $kinds = $class->learners->map(fn (Learner $l) => ClassLevel::bandOf($l) === 'non')->unique();
            $this->assertCount(1, $kinds, "{$class->name} holds one kind of reader");
            $this->assertSame(str_contains($class->name, 'Non-readers'), $kinds->first(), $class->name);
            $this->assertSame([], ReadingLevel::levelChecks($class->learners), "{$class->name} raises no flag");

            foreach ($class->learners as $learner) {
                $this->assertSame($class->grade_level, $learner->grade_level);
                $this->assertNull(ClassLevel::joinRefusal($class->teacher, $class, $learner), "{$learner->first_name} in {$class->name}");
            }
        }

        $this->assertSame(5, ActivityAssignment::whereNotNull('class_id')->count(), 'one activity for each whole class');
        foreach (ActivityAssignment::with('activity')->get() as $assignment) {
            $receivers = $assignment->class_id ? Learner::where('class_id', $assignment->class_id)->get() : collect([Learner::find($assignment->learner_id)]);
            foreach ($receivers as $learner) {
                $verdict = ActivityFit::forLearner($assignment->activity, $learner)['verdict'];
                $this->assertNotSame(ActivityFit::BLOCKED, $verdict, "{$assignment->activity->title} for {$learner->first_name}");
            }
        }
    }

    public function test_the_live_steps_are_ready(): void
    {
        $this->load();
        $rosario = Teacher::whereHas('user', fn ($q) => $q->where('first_name', 'Rosario'))->firstOrFail();
        $readers = SchoolClass::where('name', 'Sampaguita (Readers)')->with('learners.readingSessions')->firstOrFail();
        $starters = SchoolClass::where('name', 'Rosal (Non-readers)')->with('learners.readingSessions')->firstOrFail();

        $this->assertNull(ClassLevel::joinRefusal($rosario, $readers, $this->named('Sofia')));
        $this->assertStringContainsString('cannot read yet', ClassLevel::joinRefusal($rosario, $readers, $this->named('Liam')));
        $this->assertNull(ClassLevel::joinRefusal($rosario, $starters, $this->named('Liam')));
        $this->assertNull($this->named('Alexa')->reading_rung);

        // One more great reading, on the activity not read yet, moves the child up exactly one step.
        $star = $this->named('Nathaniel');
        $unread = ActivityAssignment::where('learner_id', $star->id)->with('activity')->get()->pluck('activity')
            ->first(fn ($a) => ! ReadingSession::where('learner_id', $star->id)->where('activity_id', $a->id)->where('session_type', 'Practice')->exists());
        $this->assertNotNull($unread);
        $result = app(ReadingProgression::class)->evaluate($star, $unread, 95.0);
        $this->assertSame('up', $result['moved']);
        $this->assertSame(3, $result['rungAfter']);

        $kinds = app(TeacherAlerts::class)->forTeacher($rosario, withSuggestions: false)->pluck('kind');
        $this->assertContains('support', $kinds, 'a reader who needs help');
        $this->assertContains('start', $kinds, 'a child who is just starting to read');
    }

    public function test_loading_twice_changes_nothing_and_removing_deletes_only_test_accounts(): void
    {
        $keep = User::create(['first_name' => 'Real', 'last_name' => 'Person', 'email' => 'keep@example.com', 'password' => 'Passw0rd!123', 'user_type' => 'Teacher']);
        Teacher::create(['user_id' => $keep->id, 'school_name' => 'S', 'employee_id' => 'K1', 'status' => 'Active', 'free_generation_credits_remaining' => 2]);
        $lookalike = User::create(['first_name' => 'Demo', 'last_name' => 'Parent', 'email' => 'tbtest.person@school.edu.ph', 'password' => 'Passw0rd!123', 'user_type' => 'Parent']);

        $this->load();
        $this->assertFalse(app(TestDataService::class)->load(self::PASSWORD, self::PIN));
        $this->assertSame(33, Learner::count());

        $this->assertSame(20, app(TestDataService::class)->remove());

        $this->assertSame([$keep->id, $lookalike->id], User::orderBy('id')->pluck('id')->all());
        foreach (['learners', 'classes', 'reading_sessions', 'activities', 'activity_assignments', 'open_repository_listings', 'parent_learners', 'learner_badges', 'personal_word_bank'] as $table) {
            if (Schema::hasTable($table)) {
                $this->assertDatabaseCount($table, 0);
            }
        }
    }

    public function test_the_live_site_needs_its_own_password_and_pin_and_never_prints_them(): void
    {
        $this->app['env'] = 'production';
        Storage::fake('local');

        config(['test_data.action' => null]);
        $this->artisan('testdata sync')->assertSuccessful();
        config(['test_data.action' => 'load', 'test_data.password' => 'short', 'test_data.pin' => self::PIN]);
        $this->artisan('testdata sync')->assertFailed();
        config(['test_data.password' => self::PASSWORD, 'test_data.pin' => '1111']);
        $this->artisan('testdata sync')->assertFailed();
        $this->assertSame(0, User::count());

        config(['test_data.pin' => self::PIN]);
        $this->assertSame(0, Artisan::call('testdata', ['action' => 'sync']));
        $printed = Artisan::output();

        $this->assertSame(33, Learner::count());
        $this->assertStringContainsString('have no learning path yet', $printed);
        $this->assertStringContainsString('tbtest.maria.santos@example.com', $printed);
        $this->assertStringNotContainsString(self::PASSWORD, $printed);
        $this->assertStringNotContainsString('PIN for every child', $printed);
        Storage::disk('local')->assertMissing('test-accounts.txt');
    }
}
