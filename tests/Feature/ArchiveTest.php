<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\Learner;
use App\Models\Notification;
use App\Models\ParentAccount;
use App\Models\PromotionRecord;
use App\Models\ReadingSession;
use App\Models\SchoolClass;
use App\Models\Teacher;
use App\Models\User;
use App\Services\ArchiveService;
use App\Support\LearnerCode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Archive, not delete (the panel asked for no hard delete). A child or a whole account is hidden, signed out and KEPT, and can be brought
 * back. ArchiveService holds the rules for the website and the phone app; a class has its own tests (TeacherClassArchiveTest). Erasing for
 * good is the Admin's alone (DataErasureTest).
 */
class ArchiveTest extends TestCase
{
    use RefreshDatabase;

    private int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
    }

    /** @return array{0: User, 1: ParentAccount} */
    private function parent(string $first = 'Carla'): array
    {
        $n = ++$this->seq;
        $user = User::create(['first_name' => $first, 'last_name' => "Domingo{$n}", 'email' => "arch{$n}@example.com", 'password' => 'Passw0rd!', 'user_type' => 'Parent']);
        $user->forceFill(['email_verified_at' => now()])->save();

        return [$user, ParentAccount::create(['user_id' => $user->id])];
    }

    /** @return array{0: User, 1: Teacher, 2: SchoolClass} */
    private function teacher(): array
    {
        $n = ++$this->seq;
        $user = User::create(['first_name' => 'Elena', 'last_name' => "Reyes{$n}", 'email' => "archt{$n}@example.com", 'password' => 'Passw0rd!', 'user_type' => 'Teacher']);
        $user->forceFill(['email_verified_at' => now()])->save();
        $teacher = Teacher::create(['user_id' => $user->id, 'school_name' => 'Rizal ES', 'employee_id' => "AR{$n}", 'status' => 'Active', 'free_generation_credits_remaining' => 2, 'grades_handled' => ['Grade 1']]);
        $class = SchoolClass::create(['teacher_id' => $teacher->id, 'name' => 'Sampaguita', 'grade_level' => 'Grade 1', 'section' => 'Sampaguita', 'school_year' => SchoolClass::currentSchoolYear()]);

        return [$user, $teacher, $class];
    }

    private function child(ParentAccount $parent, string $name = 'Mia', ?SchoolClass $class = null): Learner
    {
        $kid = Learner::create([
            'learner_code' => LearnerCode::generate(), 'class_id' => $class?->id, 'first_name' => $name, 'last_name' => 'Cruz', 'grade_level' => 'Grade 1',
            'pin' => Hash::make('2580'), 'avatar_id' => 'A', 'mastery_level' => 'Beginning', 'reading_rung' => 2,
        ]);
        $parent->learners()->attach($kid->id, ['relationship' => 'Mother', 'is_creator' => true, 'linked_at' => now()]);

        return $kid;
    }

    private function link(ParentAccount $parent, Learner $kid): void
    {
        $parent->learners()->attach($kid->id, ['relationship' => 'Father', 'is_creator' => false, 'linked_at' => now()]);
    }

    private function as_(User $user): static
    {
        $this->app['auth']->forgetGuards();

        return $this->actingAs($user);
    }

    private function api(string $token): static
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($token);
    }

    // ------------------------------------------------------------------ a child

    public function test_a_guardian_archives_a_child_it_is_hidden_and_kept(): void
    {
        [$tUser, , $class] = $this->teacher();
        [$user, $parent] = $this->parent();
        $kid = $this->child($parent, 'Mia', $class);
        $activity = Activity::create(['grade_level' => 'Grade 1', 'competency' => 'foundational_reading', 'competency_label' => 'Foundational Reading', 'activity_type' => 'word_reading', 'difficulty_tier' => 'Easy', 'title' => 'Words', 'instructions' => 'Read.', 'passage_text' => 'cat dog', 'status' => 'Approved']);
        ReadingSession::create(['learner_id' => $kid->id, 'activity_id' => $activity->id, 'session_type' => 'Practice', 'initiated_by' => 'Parent', 'accuracy_percent' => 80]);
        $kid->createToken('mobile');

        $this->as_($user)->post(route('parent.children.archive', $kid))
            ->assertRedirect(route('parent.children.index'))->assertSessionHas('status', 'Mia is archived.');

        $kept = Learner::find($kid->id);
        $this->assertNotNull($kept, 'nothing is deleted');
        $this->assertNotNull($kept->archived_at);
        $this->assertSame('guardian', $kept->archived_by);
        $this->assertNull($kept->class_id, 'an archived child leaves the class');
        $this->assertSame(0, DB::table('personal_access_tokens')->where('tokenable_type', Learner::class)->count(), 'the phone is signed out');
        $this->assertSame(1, ReadingSession::where('learner_id', $kid->id)->count(), 'readings are kept');
        $this->assertSame([], $parent->learners()->pluck('learners.id')->all(), 'out of the normal lists');
        $this->assertSame([$kid->id], $parent->archivedLearners()->pluck('learners.id')->all());

        $note = Notification::where('recipient_user_id', $tUser->id)->where('type', Notification::TYPE_LEARNER_REMOVED)->value('message');
        $this->assertSame('A learner in Sampaguita was archived by their family.', $note, 'the teacher is told, without a name');

        $page = $this->as_($user)->get(route('parent.children.index'))->assertOk();
        $page->assertSee('Archived children')->assertSee(route('parent.children.restore', $kid->id), false);
        $page->assertDontSee("Archive Mia's profile", false);
        $this->as_($tUser)->get(route('teacher.classes.index'))->assertOk()->assertDontSee('Mia Cruz');
    }

    public function test_the_other_guardian_is_told_and_can_restore(): void
    {
        [$user, $parent] = $this->parent('Carla');
        [$other, $otherParent] = $this->parent('Rosa');
        $kid = $this->child($parent);
        $this->link($otherParent, $kid);

        $this->as_($user)->post(route('parent.children.archive', $kid));

        $note = Notification::where('recipient_user_id', $other->id)->where('type', Notification::TYPE_CHILD_ARCHIVED)->value('message');
        $this->assertSame("Carla archived Mia's profile. Restore it from Archived children.", $note);
        $this->assertSame(0, Notification::where('recipient_user_id', $user->id)->where('type', Notification::TYPE_CHILD_ARCHIVED)->count());

        $this->as_($other)->post(route('parent.children.restore', $kid->id))->assertRedirect(route('parent.children.index'))->assertSessionHas('status', 'Mia is back.');

        $this->assertNull($kid->fresh()->archived_at);
        $this->assertNull($kid->fresh()->archived_by);
        $this->assertCount(1, $parent->learners()->get());
    }

    public function test_a_stranger_cannot_archive_or_restore_a_child(): void
    {
        [$user, $parent] = $this->parent();
        [$stranger] = $this->parent('Rosa');
        $kid = $this->child($parent);

        $this->as_($stranger)->post(route('parent.children.archive', $kid))->assertNotFound();
        $this->assertNull($kid->fresh()->archived_at);

        $this->as_($user)->post(route('parent.children.archive', $kid));
        $this->as_($stranger)->post(route('parent.children.restore', $kid->id))->assertNotFound();
        $this->assertNotNull($kid->fresh()->archived_at);
    }

    public function test_an_archived_child_cannot_sign_in_and_is_told_why_only_with_the_right_pin(): void
    {
        [$user, $parent] = $this->parent();
        $kid = $this->child($parent);
        app(ArchiveService::class)->archiveChild($user, $kid);

        $this->postJson('/api/learner/login', ['learner_code' => $kid->learner_code, 'pin' => '2580'])
            ->assertStatus(422)->assertJsonPath('errors.pin.0', 'This profile is archived. Ask your grown-up to restore it.');
        $wrong = $this->postJson('/api/learner/login', ['learner_code' => $kid->learner_code, 'pin' => '9999'])->assertStatus(422);
        $this->assertStringNotContainsString('archived', $wrong->getContent(), 'a wrong PIN learns nothing about the profile');
        $this->post(route('learner.login.submit'), ['learner_code' => $kid->learner_code, 'pin' => '2580'])->assertSessionHasErrors('pin');
        $this->assertFalse(auth('learner')->check());
    }

    public function test_a_child_already_signed_in_on_the_website_is_signed_out_when_archived(): void
    {
        [$user, $parent] = $this->parent();
        $kid = $this->child($parent);
        $this->actingAs($kid, 'learner');
        app(ArchiveService::class)->archiveChild($user, $kid);

        $this->get(route('learner.dashboard'))->assertRedirect(route('learner.login'));
        $this->assertFalse(auth('learner')->check());
    }

    public function test_an_archived_child_is_not_found_by_code_and_cannot_be_linked_again(): void
    {
        [$tUser, , $class] = $this->teacher();
        [$user, $parent] = $this->parent();
        [$rosa] = $this->parent('Rosa');
        $kid = $this->child($parent);
        app(ArchiveService::class)->archiveChild($user, $kid);

        $this->as_($tUser)->post(route('teacher.classes.join-learner', $class), ['learner_code' => $kid->learner_code])->assertSessionHasErrors();
        $this->assertNull($kid->fresh()->class_id);

        $this->as_($rosa)->post(route('parent.children.link.submit'), ['learner_code' => $kid->learner_code, 'pin' => '2580', 'relationship' => 'Father', 'guardian_confirm' => '1'])
            ->assertSessionHasErrors('learner_code');
        $this->assertSame(1, $kid->parents()->count());
    }

    public function test_an_archived_child_is_not_offered_to_be_claimed_after_promotion(): void
    {
        [$tUser, $teacher] = $this->teacher();
        [$user, $parent] = $this->parent();
        $kid = $this->child($parent);
        PromotionRecord::create(['learner_id' => $kid->id, 'released_by_teacher_id' => $teacher->id, 'next_grade' => 'Grade 2', 'status' => 'Pending']);
        app(ArchiveService::class)->archiveChild($user, $kid);

        $this->as_($tUser)->get(route('teacher.promotions.index'))->assertOk()->assertDontSee('Mia Cruz');
        $this->api($tUser->createToken('m')->plainTextToken)->getJson('/api/teacher/promotions')->assertOk()->assertDontSee('Mia');
    }

    public function test_the_phone_app_archives_and_restores_a_child_the_same_way(): void
    {
        [$user, $parent] = $this->parent();
        $kid = $this->child($parent);
        $token = $user->createToken('mobile')->plainTextToken;

        $this->api($token)->postJson("/api/parent/children/{$kid->id}/archive")->assertOk()->assertJsonPath('message', 'Mia is archived.');
        $this->api($token)->getJson('/api/parent/children')->assertOk()->assertJsonCount(0, 'children')->assertJsonPath('archived.0.id', $kid->id)->assertJsonPath('archived.0.firstName', 'Mia');
        $this->api($token)->getJson("/api/parent/children/{$kid->id}/progress")->assertNotFound();

        $this->api($token)->postJson("/api/parent/children/{$kid->id}/restore")->assertOk()->assertJsonPath('message', 'Mia is back.');
        $this->api($token)->getJson('/api/parent/children')->assertOk()->assertJsonCount(1, 'children')->assertJsonCount(0, 'archived');

        [$rosa] = $this->parent('Rosa');
        $this->api($rosa->createToken('m')->plainTextToken)->postJson("/api/parent/children/{$kid->id}/archive")->assertNotFound();
    }

    public function test_a_childs_phone_token_stops_working_at_once(): void
    {
        [$user, $parent] = $this->parent();
        $kid = $this->child($parent);
        $token = $kid->createToken('mobile')->plainTextToken;
        // Even a token that somehow survives is refused.
        $kid->forceFill(['archived_at' => now(), 'archived_by' => 'guardian'])->save();

        $this->api($token)->getJson('/api/learner/dashboard')->assertUnauthorized()->assertJsonPath('message', 'This profile is archived. Ask your grown-up to restore it.');
        $this->assertSame(0, DB::table('personal_access_tokens')->count());
    }

    // ------------------------------------------------------------------ a whole account

    public function test_what_archiving_an_account_would_do_is_told_first_in_plain_words(): void
    {
        [$user, $parent] = $this->parent();
        [, $otherParent] = $this->parent('Rosa');
        $this->child($parent, 'Mia');
        $shared = $this->child($parent, 'Ben');
        $this->link($otherParent, $shared);

        $impact = app(ArchiveService::class)->accountImpact($user);

        $this->assertSame(['Mia'], $impact['archived']);
        $this->assertSame(['Ben'], $impact['kept']);
        $text = implode(' ', $impact['lines']);
        $this->assertStringContainsString('Mia will be archived with it', $text);
        $this->assertStringContainsString('Ben stays for the other guardian', $text);
        $this->assertStringContainsString('Sign in again to bring it back', $text);
        $this->as_($user)->get(route('parent.profile.edit'))->assertOk()->assertSee('Archive my account')->assertDontSee('Delete my account');
    }

    public function test_a_parent_archives_the_account_and_signing_in_again_brings_it_back(): void
    {
        [$user, $parent] = $this->parent();
        $mia = $this->child($parent, 'Mia');
        $before = $this->child($parent, 'Ben');
        app(ArchiveService::class)->archiveChild($user, $before); // archived on purpose, earlier
        $user->createToken('mobile');

        $this->as_($user)->post(route('profile.archive'))->assertRedirect('/')->assertSessionHas('status', 'Your account is archived. Sign in again to bring it back.');
        $this->assertGuest();

        $this->assertNotNull($user->fresh()->archived_at);
        $this->assertSame(0, DB::table('personal_access_tokens')->where('tokenable_type', User::class)->count());
        $this->assertSame('account', $mia->fresh()->archived_by, 'a child with no other guardian goes with the account');

        $this->post(route('login.submit'), ['email' => $user->email, 'password' => 'Passw0rd!'])->assertSessionHas('status', 'Welcome back. Your account is restored.');

        $this->assertNull($user->fresh()->archived_at);
        $this->assertNull($mia->fresh()->archived_at, 'brought back with the account');
        $this->assertNotNull($before->fresh()->archived_at, 'what was archived on purpose stays archived');
    }

    public function test_a_wrong_password_does_not_bring_an_archived_account_back(): void
    {
        [$user] = $this->parent();
        app(ArchiveService::class)->archiveAccount($user);

        $this->post(route('login.submit'), ['email' => $user->email, 'password' => 'nope']);

        $this->assertNotNull($user->fresh()->archived_at);
    }

    public function test_a_teacher_archives_the_account_the_classes_go_with_it_and_come_back_empty(): void
    {
        [$user, $teacher, $class] = $this->teacher();
        [, $parent] = $this->parent();
        $kid = $this->child($parent, 'Mia', $class);

        $this->as_($user)->post(route('profile.archive'))->assertRedirect('/');

        $this->assertNull(SchoolClass::find($class->id));
        $this->assertSame('account', SchoolClass::withArchived()->find($class->id)->archived_by);
        $this->assertNull($kid->fresh()->class_id);
        $this->assertNull($kid->fresh()->archived_at, "the child is the family's, so the child is not archived");

        $this->post(route('login.submit'), ['email' => $user->email, 'password' => 'Passw0rd!']);

        $this->assertNotNull(SchoolClass::find($class->id));
        $this->assertNull($kid->fresh()->class_id, 'learners are added again by code');
        $this->assertNotNull(Teacher::find($teacher->id));
    }

    public function test_the_phone_app_archives_the_account_and_signing_in_again_restores_it(): void
    {
        [$user, $parent] = $this->parent();
        $kid = $this->child($parent);
        $token = $user->createToken('mobile')->plainTextToken;

        $info = $this->api($token)->getJson('/api/auth/account/archive-info')->assertOk();
        $this->assertStringContainsString('Mia will be archived with it', $info->json('lines.0'));

        $this->api($token)->postJson('/api/auth/profile/archive')->assertOk()->assertJsonPath('message', 'Your account is archived. Sign in again to bring it back.');
        $this->api($token)->getJson('/api/auth/me')->assertUnauthorized();
        $this->assertNotNull($kid->fresh()->archived_at);

        $this->app['auth']->forgetGuards();
        $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => 'Passw0rd!'])->assertOk()->assertJsonPath('restored', true);
        $this->assertNull($kid->fresh()->archived_at);
    }

    public function test_the_admin_list_says_which_accounts_are_archived(): void
    {
        [$user] = $this->parent();
        app(ArchiveService::class)->archiveAccount($user);
        $admin = User::create(['first_name' => 'Ada', 'last_name' => 'Admin', 'email' => 'ada@example.com', 'password' => 'Passw0rd!', 'user_type' => 'Admin', 'status' => 'Active']);

        $this->as_($admin)->get(route('admin.accounts'))->assertOk()->assertSee($user->email)->assertSee('>Archived</span>', false);
    }

    public function test_an_admin_account_cannot_be_archived(): void
    {
        $admin = User::create(['first_name' => 'Ada', 'last_name' => 'Admin', 'email' => 'ada@example.com', 'password' => 'Passw0rd!', 'user_type' => 'Admin', 'status' => 'Active']);
        $admin->forceFill(['email_verified_at' => now()])->save();

        $this->as_($admin)->post(route('profile.archive'))->assertForbidden();
        $this->api($admin->createToken('x')->plainTextToken)->postJson('/api/auth/profile/archive')->assertForbidden();
        $this->assertNull($admin->fresh()->archived_at);
    }
}
