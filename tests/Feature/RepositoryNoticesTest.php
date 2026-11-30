<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\Learner;
use App\Models\Notification;
use App\Models\OpenRepositoryListing;
use App\Models\ParentAccount;
use App\Models\RepositoryUnlock;
use App\Models\Teacher;
use App\Models\User;
use App\Services\ParentRepositoryService;
use App\Services\TeacherActivityService;
use App\Support\LearnerCode;
use App\Support\TeacherNav;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * The messages the shared activity list sends: the teacher hears of a share and of ratings, the parents of that grade hear of a
 * new shared activity, and nobody learns which parent or child rated.
 */
class RepositoryNoticesTest extends TestCase
{
    use RefreshDatabase;

    private int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();
        config(['payments.mode' => 'demo', 'payments.enabled' => false]);
        Http::fake();
    }

    private function user(string $type, string $first = 'Pat'): User
    {
        $n = ++$this->seq;
        $user = User::create(['first_name' => $first, 'last_name' => "Tester{$n}", 'email' => "rn{$n}@example.com", 'password' => 'Passw0rd!123', 'user_type' => $type]);
        $user->forceFill(['email_verified_at' => now()])->save();

        return $user;
    }

    private function teacher(): Teacher
    {
        $user = $this->user('Teacher', 'Tina');

        return Teacher::create(['user_id' => $user->id, 'school_name' => 'S', 'employee_id' => 'E'.$user->id, 'status' => 'Active', 'free_generation_credits_remaining' => 2, 'grades_handled' => ['Grade 1']]);
    }

    /** @return array{0: ParentAccount, 1: list<Learner>} */
    private function family(array $grades, string $status = 'Active'): array
    {
        $user = $this->user('Parent', 'Paula');
        $user->forceFill(['status' => $status])->save();
        $parent = ParentAccount::create(['user_id' => $user->id]);
        $children = [];
        foreach ($grades as $grade) {
            $child = Learner::create(['learner_code' => LearnerCode::generate(), 'first_name' => 'Kiko'.(++$this->seq), 'last_name' => 'Tester', 'grade_level' => $grade,
                'pin' => Hash::make('2759'), 'avatar_id' => 'A', 'mastery_level' => 'Beginning', 'reading_rung' => 2]);
            $parent->learners()->attach($child->id, ['relationship' => null, 'is_creator' => true, 'linked_at' => now()]);
            $children[] = $child;
        }

        return [$parent->fresh(), $children];
    }

    private function activity(Teacher $teacher, string $title = 'The Big Sun'): Activity
    {
        return Activity::create(['created_by_teacher_id' => $teacher->id, 'grade_level' => 'Grade 1', 'competency' => 'foundational_reading', 'competency_label' => 'Foundational Reading',
            'activity_type' => 'word_reading', 'title' => $title, 'instructions' => 'Read.', 'passage_text' => 'sun sky tree', 'reference_text' => 'sun sky tree', 'word_count' => 3, 'status' => 'Approved', 'difficulty_tier' => 'Easy']);
    }

    private function share(Teacher $teacher, array $price = ['price_type' => 'Free', 'price' => 0]): OpenRepositoryListing
    {
        $activity = $this->activity($teacher);
        app(TeacherActivityService::class)->share($teacher, $activity, $price);

        return OpenRepositoryListing::where('activity_id', $activity->id)->firstOrFail();
    }

    private function unlock(ParentAccount $parent, OpenRepositoryListing $listing, Learner $child): void
    {
        RepositoryUnlock::create(['listing_id' => $listing->id, 'parent_id' => $parent->id, 'learner_id' => $child->id, 'amount_paid' => 0]);
    }

    private function phone(User $user): static
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($user->createToken('mobile')->plainTextToken);
    }

    public function test_sharing_tells_the_teacher_and_only_the_parents_of_that_grade(): void
    {
        $teacher = $this->teacher();
        [$both, $children] = $this->family(['Grade 1', 'Grade 1', 'Grade 3']);
        [$other] = $this->family(['Grade 2']);
        [$off] = $this->family(['Grade 1'], 'Inactive');

        $this->share($teacher, ['price_type' => 'Paid', 'price' => 35]);

        $mine = Notification::where('recipient_user_id', $teacher->user_id)->get();
        $this->assertCount(1, $mine);
        $this->assertSame(Notification::TYPE_ACTIVITY_SHARED, $mine[0]->type);
        $this->assertSame('"The Big Sun" is now shared in the Repository (₱35). You earned 2 free credits.', $mine[0]->message);
        $this->assertFalse($mine[0]->is_read);
        $this->assertNotNull($mine[0]->timestamp);

        $told = Notification::where('recipient_user_id', $both->user_id)->orderBy('learner_id')->get();
        $this->assertSame([$children[0]->id, $children[1]->id], $told->pluck('learner_id')->all(), 'one message under each Grade 1 child');
        $this->assertSame('A new Grade 1 reading activity was shared: "The Big Sun" (₱35). See it in Activities.', $told[0]->message);
        $this->assertSame(0, Notification::whereIn('recipient_user_id', [$other->user_id, $off->user_id])->count());
    }

    public function test_a_rating_tells_the_teacher_once_and_names_nobody(): void
    {
        $teacher = $this->teacher();
        [$parent, [$child]] = $this->family(['Grade 1']);
        $listing = $this->share($teacher);
        $this->unlock($parent, $listing, $child);
        $rating = fn () => Notification::where('recipient_user_id', $teacher->user_id)->where('type', Notification::TYPE_ACTIVITY_RATED)->orderBy('id')->pluck('message')->all();

        app(ParentRepositoryService::class)->rate($parent, $listing, $child, 4, 'My child Kiko liked it');
        $this->assertSame(['A parent gave "The Big Sun" 4 out of 5 stars.'], $rating());

        app(ParentRepositoryService::class)->rate($parent, $listing, $child, 4, 'Again');
        $this->assertCount(1, $rating(), 'the same stars again say nothing new');

        app(ParentRepositoryService::class)->rate($parent, $listing, $child, 2, null);
        $this->assertSame('A parent changed their rating of "The Big Sun" to 2 out of 5 stars.', $rating()[1]);

        foreach (Notification::where('recipient_user_id', $teacher->user_id)->get() as $note) {
            $this->assertNull($note->learner_id);
            $this->assertStringNotContainsString('Kiko', $note->message);
            $this->assertStringNotContainsString($parent->user->last_name, $note->message);
        }
    }

    public function test_the_teacher_reads_them_apart_from_learner_messages_and_the_menu_counts_them(): void
    {
        $teacher = $this->teacher();
        $this->share($teacher);
        Notification::create(['recipient_user_id' => $teacher->user_id, 'learner_id' => null, 'type' => Notification::TYPE_GRADES_APPROVED, 'message' => 'Your grades were confirmed.']);

        $this->assertSame(1, TeacherNav::counts($teacher->user)['news']);

        $this->actingAs($teacher->user)->get(route('teacher.notifications.index'))->assertOk()
            ->assertSee('Shared activities')->assertSee('1 new message about activities you shared.')->assertDontSee('is now shared in the Repository');
        $this->actingAs($teacher->user)->get(route('teacher.notifications.index', ['filter' => 'shared']))->assertOk()
            ->assertSee('is now shared in the Repository (Free)')->assertDontSee('Your grades were confirmed.');
        $this->actingAs($teacher->user)->get(route('teacher.dashboard'))->assertOk()->assertSee('1 new message about shared activities');

        // Clearing the learner messages leaves the shared ones unread, and the other way round.
        $this->actingAs($teacher->user)->post(route('notifications.mark-all-read'), ['only' => 'routine']);
        $this->assertSame(1, TeacherNav::counts($teacher->user)['news']);
        $this->actingAs($teacher->user)->post(route('notifications.mark-all-read'), ['only' => 'shared']);
        $this->assertSame(0, TeacherNav::counts($teacher->user)['news']);
    }

    public function test_a_parent_sees_the_new_activity_under_updates(): void
    {
        $teacher = $this->teacher();
        [$parent] = $this->family(['Grade 1']);
        $this->share($teacher);

        $this->actingAs($parent->user)->get(route('parent.notifications.index', ['filter' => 'routine']))->assertOk()
            ->assertSee('New shared activity')->assertSee('The Big Sun');
        $this->phone($parent->user)->getJson('/api/parent/alerts?filter=routine')->assertOk()
            ->assertJsonPath('alerts.0.type', Notification::TYPE_NEW_SHARED_ACTIVITY)->assertJsonPath('unread', 1);
    }

    public function test_the_phone_shows_and_clears_a_teachers_own_messages_only(): void
    {
        $teacher = $this->teacher();
        $stranger = $this->teacher();
        [$parent] = $this->family(['Grade 1']);
        $this->share($teacher);
        $note = Notification::where('recipient_user_id', $teacher->user_id)->firstOrFail();
        $parents = Notification::where('recipient_user_id', $parent->user_id)->firstOrFail();

        $this->phone($teacher->user)->getJson('/api/teacher/alerts')->assertOk()
            ->assertJsonPath('newsUnread', 1)->assertJsonPath('news.0.id', $note->id)->assertJsonPath('news.0.rating', false);
        $this->phone($teacher->user)->getJson('/api/teacher/home')->assertOk()->assertJsonPath('counts.news', 1);

        $this->phone($stranger->user)->postJson("/api/teacher/news/{$note->id}/read")->assertNotFound();
        $this->phone($teacher->user)->postJson("/api/teacher/news/{$parents->id}/read")->assertNotFound();
        $this->phone($parent->user)->postJson("/api/teacher/news/{$note->id}/read")->assertForbidden();
        $this->assertFalse($note->fresh()->is_read);

        $this->phone($teacher->user)->postJson("/api/teacher/news/{$note->id}/read")->assertOk()->assertJsonPath('newsUnread', 0);
        $this->assertTrue($note->fresh()->is_read);
        $this->phone($teacher->user)->postJson('/api/teacher/news/read-all')->assertOk()->assertJsonPath('newsUnread', 0);
        $this->assertFalse($parents->fresh()->is_read, 'a parent keeps their own unread message');
    }
}
