<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\AdminAction;
use App\Models\DataErasure;
use App\Models\Learner;
use App\Models\Notification;
use App\Models\OpenRepositoryListing;
use App\Models\ParentAccount;
use App\Models\PersonalWordBank;
use App\Models\PromotionRecord;
use App\Models\ReadingSession;
use App\Models\RepositoryRating;
use App\Models\RepositoryUnlock;
use App\Models\SchoolClass;
use App\Models\Teacher;
use App\Models\User;
use App\Services\ArchiveService;
use App\Services\DataErasureService;
use App\Support\LearnerCode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Erasing an account FOR GOOD. Since 2026-12-07 only the Admin does this, on a written request (everyone else archives: ArchiveTest).
 * DataErasureService holds every rule; these check that what is erased is really gone, archived or not, while what must stay (the
 * children of someone else, the activities a teacher wrote) stays.
 */
class DataErasureTest extends TestCase
{
    use RefreshDatabase;

    private int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        Storage::fake('public');
    }

    /** @return array{0: User, 1: ParentAccount} */
    private function parent(string $first = 'Carla'): array
    {
        $n = ++$this->seq;
        $user = User::create(['first_name' => $first, 'last_name' => "Domingo{$n}", 'email' => "erase{$n}@example.com", 'password' => 'Passw0rd!', 'user_type' => 'Parent']);
        $user->forceFill(['email_verified_at' => now()])->save();

        return [$user, ParentAccount::create(['user_id' => $user->id])];
    }

    /** @return array{0: User, 1: Teacher} */
    private function teacher(): array
    {
        $n = ++$this->seq;
        $user = User::create(['first_name' => 'Elena', 'last_name' => "Reyes{$n}", 'email' => "teach{$n}@example.com", 'password' => 'Passw0rd!', 'user_type' => 'Teacher']);
        $user->forceFill(['email_verified_at' => now()])->save();

        return [$user, Teacher::create(['user_id' => $user->id, 'school_name' => 'Rizal ES', 'employee_id' => "E{$n}", 'status' => 'Active', 'free_generation_credits_remaining' => 2, 'grades_handled' => ['Grade 1']])];
    }

    private function admin(): User
    {
        $a = User::create(['first_name' => 'Ada', 'last_name' => 'Admin', 'email' => 'ada'.++$this->seq.'@example.com', 'password' => 'Passw0rd!', 'user_type' => 'Admin', 'status' => 'Active']);
        $a->forceFill(['email_verified_at' => now()])->save();

        return $a;
    }

    private function child(ParentAccount $parent, string $name = 'Mia', ?SchoolClass $class = null): Learner
    {
        $kid = Learner::create([
            'learner_code' => LearnerCode::generate(), 'class_id' => $class?->id, 'first_name' => $name, 'last_name' => 'Cruz', 'grade_level' => 'Grade 1',
            'pin' => Hash::make('2580'), 'avatar_id' => 'A', 'mastery_level' => 'Beginning', 'reading_rung' => 1,
        ]);
        $parent->learners()->attach($kid->id, ['relationship' => 'Mother', 'is_creator' => true, 'linked_at' => now()]);

        return $kid;
    }

    private function activity(?Teacher $t, array $o = []): Activity
    {
        return Activity::create($o + [
            'created_by_teacher_id' => $t?->id, 'grade_level' => 'Grade 1', 'competency' => 'foundational_reading', 'competency_label' => 'Foundational Reading',
            'activity_type' => 'word_reading', 'difficulty_tier' => 'Easy', 'title' => 'Words', 'instructions' => 'Read.', 'passage_text' => 'cat dog', 'status' => 'Approved',
        ]);
    }

    /** Rows about a child in every table that can hold any, so a test can say "nothing is left". */
    private function fillChild(Learner $kid, User $guardian): void
    {
        $activity = $this->activity(null);
        $session = ReadingSession::create(['learner_id' => $kid->id, 'activity_id' => $activity->id, 'session_type' => 'Practice', 'initiated_by' => 'Parent', 'accuracy_percent' => 80]);
        PersonalWordBank::create(['learner_id' => $kid->id, 'word' => 'hen', 'mastery_status' => 'Struggling', 'session_id' => $session->id]);
        DB::table('learner_badges')->insert(['learner_id' => $kid->id, 'badge_code' => 'first_reading', 'earned_at' => now()]);
        DB::table('game_plays')->insert(['learner_id' => $kid->id, 'game' => 'balloon-pop', 'level_reached' => 1, 'top_level_cleared' => false, 'had_perfect_round' => false, 'rounds' => 1, 'played_at' => now()]);
        Notification::create(['recipient_user_id' => $guardian->id, 'learner_id' => $kid->id, 'type' => 'Session Summary', 'message' => 'Mia read.']);
        DB::table('learner_pin_changes')->insert(['learner_id' => $kid->id, 'user_id' => $guardian->id, 'method' => 'generated', 'changed_at' => now()]);
        DB::table('consent_records')->insert(['user_id' => $guardian->id, 'learner_id' => $kid->id, 'kind' => 'child_data', 'policy_version' => '2026-10-21', 'channel' => 'web', 'accepted_at' => now()]);
        $owner = Teacher::create(['user_id' => User::create(['first_name' => 'Tess', 'last_name' => 'Owner', 'email' => 'owner'.++$this->seq.'@example.com', 'password' => 'Passw0rd!', 'user_type' => 'Teacher'])->id, 'school_name' => 'S', 'employee_id' => 'O'.$this->seq, 'status' => 'Active']);
        $listing = OpenRepositoryListing::create(['activity_id' => $this->activity($owner)->id, 'teacher_id' => $owner->id, 'price_type' => 'Free', 'price' => 0]);
        RepositoryRating::create(['listing_id' => $listing->id, 'parent_id' => ParentAccount::where('user_id', $guardian->id)->value('id'), 'learner_id' => $kid->id, 'rating' => 5, 'comment' => 'Mia loved it']);
        // A test payment for the child (config/payments.php): the record goes with the child.
        DB::table('payments')->insert(['reference' => 'TB-T-ERASE'.$kid->id, 'parent_id' => ParentAccount::where('user_id', $guardian->id)->value('id'), 'learner_id' => $kid->id, 'listing_id' => $listing->id, 'amount_centavos' => 5000, 'status' => 'paid', 'created_at' => now(), 'updated_at' => now()]);
        $kid->createToken('mobile');
    }

    private function everyRowAbout(Learner $kid): int
    {
        $total = 0;

        foreach (['notifications', 'personal_word_bank', 'learner_badges', 'game_plays', 'repository_unlocks', 'payments', 'repository_ratings', 'teacher_alert_actions', 'learner_pin_changes', 'promotion_records', 'activity_assignments', 'reading_sessions', 'parent_learners', 'consent_records', 'learner_photos'] as $table) {
            $total += DB::table($table)->where('learner_id', $kid->id)->count();
        }

        return $total + DB::table('learners')->where('id', $kid->id)->count()
            + DB::table('personal_access_tokens')->where('tokenable_type', Learner::class)->where('tokenable_id', $kid->id)->count();
    }

    private const REASON = 'A written request from the person';

    /** The Admin erases an account, the only way anything is erased for good. */
    private function erase(User $target): string
    {
        return app(DataErasureService::class)->deleteByAdmin($this->admin(), $target, self::REASON, null);
    }

    // ------------------------------------------------------------------ only the Admin erases

    public function test_nobody_else_can_delete_any_more_the_old_phone_addresses_say_update_and_remove_nothing(): void
    {
        [$user, $parent] = $this->parent();
        $kid = $this->child($parent);
        $token = $user->createToken('mobile')->plainTextToken;

        foreach (['/api/auth/profile/delete', "/api/parent/children/{$kid->id}/remove"] as $url) {
            $this->app['auth']->forgetGuards();
            $this->withToken($token)->postJson($url, ['password' => 'Passw0rd!'])->assertStatus(410)->assertJsonStructure(['message']);
        }

        $this->assertNotNull(User::find($user->id));
        $this->assertNotNull(Learner::find($kid->id));
        $this->assertNull(Learner::find($kid->id)->archived_at, 'an old app is not archived by surprise either');
        $this->assertSame(0, DataErasure::count());

        foreach (['parent.children.remove', 'profile.delete', 'teacher.classes.destroy'] as $name) {
            $this->assertFalse(Route::has($name), "the website has no {$name} address any more");
        }
    }

    public function test_a_child_cannot_use_the_account_routes(): void
    {
        [, $parent] = $this->parent();
        $kid = $this->child($parent);
        $token = $kid->createToken('mobile')->plainTextToken;

        foreach (['/api/auth/profile/delete', '/api/auth/profile/archive'] as $url) {
            $this->app['auth']->forgetGuards();
            $this->withToken($token)->postJson($url, ['password' => '2580'])->assertForbidden();
        }
        $this->assertNull($kid->fresh()->archived_at);
    }

    // ------------------------------------------------------------------ erasing a Parent account

    public function test_erasing_a_parent_account_leaves_nothing_about_a_child_with_no_other_guardian(): void
    {
        [$user, $parent] = $this->parent();
        $kid = $this->child($parent);
        $this->fillChild($kid, $user);
        Storage::disk('public')->put('avatars/mia.png', 'x');
        $kid->update(['avatar_photo_path' => 'avatars/mia.png', 'photo_version' => 1760000000]);
        DB::table('learner_photos')->insert(['learner_id' => $kid->id, 'mime' => 'image/png', 'data' => base64_encode('x'), 'updated_at' => now()]);
        $user->createToken('mobile');
        DB::table('password_reset_tokens')->insert(['email' => $user->email, 'token' => 'x', 'created_at' => now()]);
        $this->assertGreaterThan(8, $this->everyRowAbout($kid), 'the test child must have rows in every table to start with');

        $this->assertSame('The Parent account was erased with 1 child.', $this->erase($user));

        $this->assertSame(0, $this->everyRowAbout($kid), 'nothing about the child may be left, in any table');
        Storage::disk('public')->assertMissing('avatars/mia.png');
        $this->assertNull(User::find($user->id));
        $this->assertNull(ParentAccount::find($parent->id));
        $this->assertSame(0, DB::table('personal_access_tokens')->where('tokenable_type', User::class)->where('tokenable_id', $user->id)->count());
        $this->assertSame(0, DB::table('password_reset_tokens')->where('email', $user->email)->count());
    }

    public function test_an_archived_child_is_erased_with_the_account_too(): void
    {
        [$user, $parent] = $this->parent();
        $kid = $this->child($parent);
        $this->fillChild($kid, $user);
        app(ArchiveService::class)->archiveChild($user, $kid);

        $this->erase($user->fresh());

        $this->assertSame(0, $this->everyRowAbout($kid), 'archiving only hides; erasing takes the archived child as well');
    }

    public function test_an_erasure_leaves_a_record_that_holds_nothing_about_the_person(): void
    {
        [$user, $parent] = $this->parent();
        $this->child($parent);

        $this->erase($user);

        $row = DataErasure::first();
        $this->assertSame(['account', 'Parent', 'admin', 1], [$row->kind, $row->role, $row->requested_by, $row->children_erased]);
        $this->assertSame(['id', 'kind', 'role', 'requested_by', 'children_erased', 'created_at'], array_keys($row->getAttributes()));
    }

    public function test_the_shared_child_stays_with_the_other_guardian_who_keeps_the_unlock_and_is_told(): void
    {
        [$user, $parent] = $this->parent('Carla');
        [$other, $otherParent] = $this->parent('Rosa');
        $shared = $this->child($parent, 'Ben');
        $otherParent->learners()->attach($shared->id, ['relationship' => 'Father', 'is_creator' => false, 'linked_at' => now()]);
        $this->fillChild($shared, $user);
        Notification::create(['recipient_user_id' => $other->id, 'learner_id' => $shared->id, 'type' => 'Session Summary', 'message' => 'For Rosa.']);

        $teacher = $this->teacher();
        $listing = OpenRepositoryListing::create(['activity_id' => $this->activity($teacher[1])->id, 'teacher_id' => $teacher[1]->id, 'price_type' => 'Free', 'price' => 0]);
        RepositoryUnlock::create(['listing_id' => $listing->id, 'parent_id' => $parent->id, 'learner_id' => $shared->id, 'amount_paid' => 0]);

        $this->erase($user);

        $this->assertNotNull(Learner::find($shared->id), 'the other guardian still has the child');
        $this->assertSame([$otherParent->id], $shared->parents()->pluck('parents.id')->all());
        $this->assertSame(1, ReadingSession::where('learner_id', $shared->id)->count(), 'the reading history stays');
        $this->assertSame($otherParent->id, RepositoryUnlock::first()->parent_id, 'an unlock paid for the child moves to the guardian who stays');
        $this->assertSame(0, RepositoryRating::where('parent_id', $parent->id)->count(), 'ratings the erased parent gave go with them');
        $told = Notification::where('type', Notification::TYPE_GUARDIAN_REMOVED)->get();
        $this->assertSame([$other->id], $told->pluck('recipient_user_id')->all());
        $this->assertSame('Carla (Mother) is no longer a guardian of Ben.', $told->first()->message);
        $this->assertStringNotContainsString($user->last_name, $told->first()->message);
        $this->assertNotNull(User::find($other->id));
    }

    public function test_the_class_teacher_is_told_a_learner_was_removed_without_a_name(): void
    {
        [$tUser, $teacher] = $this->teacher();
        $class = SchoolClass::create(['teacher_id' => $teacher->id, 'name' => 'Sampaguita', 'grade_level' => 'Grade 1', 'section' => 'A', 'school_year' => SchoolClass::currentSchoolYear()]);
        [$user, $parent] = $this->parent();
        $this->child($parent, 'Mia', $class);
        $this->child($parent, 'Ben'); // no class, so no teacher to tell

        $this->erase($user);

        $note = Notification::where('type', Notification::TYPE_LEARNER_REMOVED)->get();
        $this->assertCount(1, $note);
        $this->assertSame($tUser->id, $note->first()->recipient_user_id);
        $this->assertNull($note->first()->learner_id);
        $this->assertSame('A learner in Sampaguita was removed. The profile was erased on request.', $note->first()->message);

        $this->app['auth']->forgetGuards();
        $this->actingAs($tUser)->get(route('teacher.notifications.index'))->assertOk()->assertSee('Learner removed')->assertSee('A learner in Sampaguita was removed');
    }

    // ------------------------------------------------------------------ erasing a Teacher account

    private function teacherWithClassroom(): array
    {
        [$user, $teacher] = $this->teacher();
        $class = SchoolClass::create(['teacher_id' => $teacher->id, 'name' => 'Sampaguita', 'grade_level' => 'Grade 1', 'section' => 'A', 'school_year' => SchoolClass::currentSchoolYear()]);
        [$pUser, $parent] = $this->parent();
        $kid = $this->child($parent, 'Mia', $class);
        $activity = $this->activity($teacher, ['teacher_notes' => 'For Sampaguita', 'generation_basis' => ['class' => 'Sampaguita', 'lines' => ['Most of the class reads short words.']]]);
        DB::table('activity_assignments')->insert(['activity_id' => $activity->id, 'assigned_by_teacher_id' => $teacher->id, 'class_id' => $class->id, 'assigned_at' => now()]);
        $listing = OpenRepositoryListing::create(['activity_id' => $activity->id, 'teacher_id' => $teacher->id, 'price_type' => 'Free', 'price' => 0]);
        RepositoryUnlock::create(['listing_id' => $listing->id, 'parent_id' => $parent->id, 'learner_id' => $kid->id, 'amount_paid' => 0]);
        ReadingSession::create(['learner_id' => $kid->id, 'activity_id' => $activity->id, 'session_type' => 'Practice', 'initiated_by' => 'Teacher', 'accuracy_percent' => 90]);

        return [$user, $teacher, $class, $kid, $activity, $listing];
    }

    public function test_erasing_a_teacher_takes_the_classes_archived_or_not_and_the_activities_lose_their_name(): void
    {
        [$user, $teacher, $class, $kid, $activity, $listing] = $this->teacherWithClassroom();
        $archived = SchoolClass::create(['teacher_id' => $teacher->id, 'name' => 'Rosal', 'grade_level' => 'Grade 1', 'section' => 'B', 'school_year' => SchoolClass::currentSchoolYear()]);
        $archived->forceFill(['archived_at' => now(), 'archived_by' => 'teacher'])->save();

        $this->erase($user);

        $this->assertNull(User::find($user->id));
        $this->assertNull(Teacher::find($teacher->id));
        $this->assertNull(SchoolClass::withArchived()->find($class->id));
        $this->assertNull(SchoolClass::withArchived()->find($archived->id), 'an archived class goes with the account');
        $this->assertNull(OpenRepositoryListing::find($listing->id));
        $this->assertSame(0, RepositoryUnlock::count());
        $this->assertSame(0, DB::table('activity_assignments')->count());

        $this->assertNotNull(Learner::find($kid->id), 'the child belongs to the parent, not the teacher');
        $this->assertNull($kid->fresh()->class_id);
        $this->assertSame(1, ReadingSession::where('learner_id', $kid->id)->count(), "the child's reading history stays");

        $kept = $activity->fresh();
        $this->assertNotNull($kept, 'the activity stays: reading history points at it');
        $this->assertNull($kept->created_by_teacher_id);
        $this->assertNull($kept->teacher_notes);
        $this->assertNull($kept->generation_basis, 'class details written into the activity are taken off it');

        $row = DataErasure::first();
        $this->assertSame(['account', 'Teacher', 'admin', 0], [$row->kind, $row->role, $row->requested_by, $row->children_erased]);
    }

    public function test_erasing_a_teacher_takes_their_own_practice_words_and_hides_but_leaves_the_starter_set(): void
    {
        [$user, $teacher] = $this->teacherWithClassroom();
        $material = app(\App\Services\PracticeMaterial::class);
        $material->addWord($teacher, 'farm');
        $material->addSentence($teacher, 'The cow eats grass');
        $material->hide($teacher, \App\Models\PracticeItem::starter()->where('text', 'cat')->first());
        $starterBefore = \App\Models\PracticeItem::starter()->count();

        $this->erase($user);

        $this->assertSame(0, \App\Models\PracticeItem::whereNotNull('teacher_id')->count());
        $this->assertSame(0, \App\Models\PracticeItemHide::count());
        $this->assertSame($starterBefore, \App\Models\PracticeItem::starter()->count(), 'the starter set belongs to nobody and stays');
    }

    public function test_a_teacher_with_learners_nobody_has_claimed_yet_cannot_be_erased_until_they_are_claimed(): void
    {
        $admin = $this->admin();
        [$user, $teacher, , $kid] = $this->teacherWithClassroom();
        $record = PromotionRecord::create(['learner_id' => $kid->id, 'released_by_teacher_id' => $teacher->id, 'next_grade' => 'Grade 2', 'status' => 'Pending']);
        $this->assertStringContainsString('released 1 learner for promotion', (string) app(DataErasureService::class)->blockedReason($user));

        $this->app['auth']->forgetGuards();
        $this->actingAs($admin)->from(route('admin.accounts'))->followingRedirects()
            ->post(route('admin.users.delete', $user), ['reason' => self::REASON])
            ->assertSee('released 1 learner for promotion');
        $this->assertNotNull(User::find($user->id));

        $record->update(['status' => 'Claimed']);
        $this->actingAs($admin)->post(route('admin.users.delete', $user), ['reason' => self::REASON])->assertSessionHasNoErrors();
        $this->assertNull(User::find($user->id));
    }

    public function test_a_teachers_running_generation_does_not_crash_or_charge_when_the_account_is_erased(): void
    {
        [$user, $teacher] = $this->teacher();
        $generation = \App\Models\ActivityGeneration::create(['teacher_id' => $teacher->id, 'status' => \App\Models\ActivityGeneration::RUNNING, 'grade_level' => 'Grade 1', 'competency' => 'foundational_reading', 'activity_type' => 'word_reading', 'levels' => ['Easy' => 1]]);

        $this->erase($user);
        (new \App\Jobs\GenerateActivitiesJob($generation->id))->handle(app(\App\Services\ActivityAiClient::class));

        $this->assertSame(0, Activity::count(), 'nothing is written for an account that no longer exists');
    }

    public function test_a_child_with_both_a_class_and_a_pending_release_leaves_no_row_anywhere(): void
    {
        [$tUser, $teacher, $class, $kid] = $this->teacherWithClassroom();
        PromotionRecord::create(['learner_id' => $kid->id, 'released_by_teacher_id' => $teacher->id, 'next_grade' => 'Grade 2', 'status' => 'Pending', 'released_from_class_id' => $class->id]);
        $parentUser = $kid->parents()->first()->user;
        $this->fillChild($kid, $parentUser);

        $this->erase($parentUser);

        $this->assertSame(0, $this->everyRowAbout($kid));
        $this->assertSame(0, PromotionRecord::count());
        $this->assertNull(app(DataErasureService::class)->blockedReason($tUser), 'the released child is gone, so nobody is left stuck');
    }

    // ------------------------------------------------------------------ the Admin screen

    public function test_the_admin_erases_an_account_on_a_written_request_with_a_reason_and_the_log_keeps_no_name(): void
    {
        $admin = $this->admin();
        [$user, $parent] = $this->parent('Carla');
        $kid = $this->child($parent);
        AdminAction::record($admin, 'confirmed_email', $user, 'I spoke with them');

        $this->app['auth']->forgetGuards();
        $this->actingAs($admin)->post(route('admin.users.delete', $user), [])->assertSessionHasErrors('reason');
        $this->actingAs($admin)->post(route('admin.users.delete', $user), ['reason' => 'Other'])->assertSessionHasErrors('note');
        $this->assertNotNull(User::find($user->id));

        $this->actingAs($admin)->post(route('admin.users.delete', $user), ['reason' => self::REASON, 'note' => 'Letter of 7 December'])
            ->assertSessionHas('status', 'The Parent account was erased with 1 child.');

        $this->assertNull(User::find($user->id));
        $this->assertNull(Learner::find($kid->id));

        $log = AdminAction::where('action', 'deleted')->first();
        $this->assertSame('a Parent account', $log->target_name);
        $this->assertSame(self::REASON, $log->detail);
        $this->assertSame('Letter of 7 December', $log->note);
        $this->assertNull($log->target_user_id);
        $this->assertStringNotContainsString('Carla', json_encode(AdminAction::all()->toArray()), 'no earlier log line may still name the person');

        $this->actingAs($admin)->get(route('admin.log'))->assertOk()->assertSee('erased')->assertSee('a Parent account');
    }

    public function test_an_admin_account_cannot_be_erased_and_only_an_admin_can_use_the_route(): void
    {
        $admin = $this->admin();
        [$other] = $this->parent();
        [$teacher] = $this->teacher();

        $this->app['auth']->forgetGuards();
        $this->actingAs($admin)->post(route('admin.users.delete', $admin), ['reason' => self::REASON])->assertForbidden();
        $this->actingAs($teacher)->post(route('admin.users.delete', $other), ['reason' => self::REASON])->assertForbidden();
        $this->assertNotNull(User::find($admin->id));
        $this->assertNotNull(User::find($other->id));
    }

    public function test_the_admin_window_says_it_is_for_a_written_request_and_cannot_be_undone(): void
    {
        $this->parent();
        $admin = $this->admin();

        $this->app['auth']->forgetGuards();
        $this->actingAs($admin)->get(route('admin.accounts'))->assertOk()
            ->assertSee('Erase account of', false)->assertSee('Only on a written request', false)->assertSee('cannot be undone', false);
    }

    public function test_the_privacy_page_describes_the_real_way_to_ask(): void
    {
        $this->get('/privacy')->assertOk()
            ->assertSee('Archive my account')
            ->assertSee('Erasing for good')
            ->assertSee('id="delete"', false);
    }
}
