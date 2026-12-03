<?php

namespace Tests\Feature;

use App\Models\AdminAction;
use App\Models\ConsentRecord;
use App\Models\LicenseDocument;
use App\Models\Notification as AppNotification;
use App\Models\Teacher;
use App\Models\User;
use App\Notifications\LicenseDecision;
use App\Services\TeacherLicenseService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * The license check (the panel's revision, December 2026): sign up without an employee ID, confirm the email, look around,
 * send the PRC license, and the Administrator approves, asks for one photo again, or rejects. TeacherLicenseService.
 */
class TeacherLicenseTest extends TestCase
{
    use RefreshDatabase;

    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';

    private int $seq = 0;

    private function teacher(array $o = []): Teacher
    {
        $n = ++$this->seq;
        $u = User::create(['first_name' => "Juana{$n}", 'last_name' => 'Reyes', 'email' => "juana{$n}@example.com", 'password' => 'Passw0rd!', 'user_type' => 'Teacher']);
        $u->forceFill(['email_verified_at' => now()])->save();

        return Teacher::create($o + ['user_id' => $u->id, 'school_name' => 'Sample ES', 'status' => 'Pending', 'grades_handled' => ['Grade 1']]);
    }

    private function admin(): User
    {
        $u = User::create(['first_name' => 'Ada', 'last_name' => 'Admin', 'email' => 'ada@example.com', 'password' => 'a-long-admin-password-1', 'user_type' => 'Admin']);
        $u->forceFill(['email_verified_at' => now()])->save();

        return $u;
    }

    private function photo(string $name = 'p.png'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, base64_decode(self::PNG));
    }

    private function license(array $o = []): array
    {
        return $o + [
            'license_no' => '0123456',
            'license_valid_until' => now()->addYears(2)->toDateString(),
            'id_photo' => $this->photo('id.png'),
            'selfie_photo' => $this->photo('selfie.png'),
            'license_consent' => '1',
        ];
    }

    public function test_signing_up_needs_no_employee_id(): void
    {
        $this->post(route('register.teacher.submit'), [
            'first_name' => 'Juana', 'last_name' => 'Reyes', 'email' => 'juana@example.com', 'password' => 'Passw0rd!x', 'password_confirmation' => 'Passw0rd!x',
            'school_name' => 'Sample ES', 'grades_mode' => 'single', 'grades_handled' => ['Grade 1'], 'accepts_terms' => '1',
        ])->assertSessionHasNoErrors();

        $t = Teacher::firstOrFail();
        $this->assertNull($t->employee_id);
        $this->assertSame('none', $t->licenseState());
        $this->get(route('register.teacher'))->assertOk()->assertDontSee('employee_id')->assertSee('verify your license');
    }

    public function test_a_new_teacher_looks_around_with_everything_locked_and_sees_the_welcome_once(): void
    {
        $t = $this->teacher();
        $this->actingAs($t->user);

        $home = $this->get(route('teacher.dashboard'))->assertOk();
        $home->assertSee('Two steps to start teaching')->assertSee('data-locked="1"', false)->assertSee('data-start="welcome"', false)->assertSee('data-auto="1"', false);

        $this->post(route('teacher.welcomed'))->assertNoContent();
        $this->assertNotNull($t->fresh()->welcomed_at);
        $this->get(route('teacher.dashboard'))->assertDontSee('data-auto="1"', false)->assertSee('data-start="license"', false);

        // Locked on the server: the website opens the Unlock window, the phone gets a JSON 403 naming the missing step.
        $this->post(route('teacher.classes.store'), ['section' => 'Rosal', 'grade_level' => 'Grade 1', 'school_year' => '2026-2027'])->assertSessionHas('unlock', 'locked');
        $this->assertDatabaseCount('classes', 0);
    }

    public function test_the_license_is_checked_before_it_is_kept(): void
    {
        $t = $this->teacher();
        $this->actingAs($t->user);

        $this->post(route('teacher.license.submit'), [])->assertSessionHasErrors(['license_no', 'license_valid_until', 'id_photo', 'selfie_photo', 'license_consent']);
        $this->post(route('teacher.license.submit'), $this->license(['license_no' => 'ABC-12']))->assertSessionHasErrors('license_no');
        $this->post(route('teacher.license.submit'), $this->license(['license_valid_until' => now()->subDay()->toDateString()]))->assertSessionHasErrors('license_valid_until');
        $this->post(route('teacher.license.submit'), $this->license(['id_photo' => UploadedFile::fake()->createWithContent('id.txt', 'not a picture')]))->assertSessionHasErrors('id_photo');

        $this->assertSame('none', $t->fresh()->licenseState());
        $this->assertSame(0, LicenseDocument::count());
    }

    public function test_sending_the_license_puts_it_in_the_admin_list_and_only_the_admin_sees_the_photos(): void
    {
        $t = $this->teacher();
        $other = $this->teacher();
        $this->actingAs($t->user)->post(route('teacher.license.submit'), $this->license())->assertSessionHasNoErrors()->assertSessionHas('unlock', 'sent');

        $t->refresh();
        $this->assertSame('review', $t->licenseState());
        $this->assertSame('0123456', $t->license_no);
        $this->assertSame(['id', 'selfie'], LicenseDocument::where('teacher_id', $t->id)->orderBy('kind')->pluck('kind')->all());
        $this->assertSame(1, ConsentRecord::where('user_id', $t->user_id)->where('kind', 'license_photos')->count());

        // A second sending while it waits is refused.
        $this->post(route('teacher.license.submit'), $this->license())->assertSessionHasErrors('license');

        // Only the Administrator opens the photos.
        $url = route('admin.teachers.license.document', [$t, 'id']);
        $this->actingAs($t->user)->get($url)->assertForbidden();
        $this->actingAs($other->user)->get($url)->assertForbidden();
        $this->actingAs($admin = $this->admin())->get($url)->assertOk()->assertHeader('Content-Type', 'image/png')->assertHeader('Cache-Control', 'no-store, private');

        $this->get(route('admin.approvals'))->assertOk()->assertSee($t->user->first_name)->assertSee('0123456')->assertDontSee($other->user->first_name);
    }

    public function test_approving_unlocks_the_license_tells_the_teacher_and_the_photos_go_after_thirty_days(): void
    {
        Notification::fake();
        $t = $this->teacher();
        $this->actingAs($t->user)->post(route('teacher.license.submit'), $this->license());

        $this->actingAs($admin = $this->admin())->post(route('admin.teachers.activate', $t))->assertSessionHas('status');

        $t->refresh();
        $this->assertSame('Active', $t->status);
        $this->assertSame('verified', $t->licenseState());
        $this->assertSame('approved', AdminAction::latest('id')->first()->action);
        $this->assertSame(1, AppNotification::where('recipient_user_id', $t->user_id)->where('type', AppNotification::TYPE_LICENSE_APPROVED)->count());
        Notification::assertSentTo($t->user, LicenseDecision::class);

        $this->assertSame(0, app(TeacherLicenseService::class)->prune());
        $this->travel(31)->days();
        $this->assertSame(2, app(TeacherLicenseService::class)->prune());
        $this->assertSame('0123456', $t->fresh()->license_no, 'the number and the decision stay');
    }

    public function test_one_photo_can_be_asked_for_again_and_only_that_one_is_replaced(): void
    {
        $t = $this->teacher();
        $this->actingAs($t->user)->post(route('teacher.license.submit'), $this->license());
        $idBefore = LicenseDocument::where('teacher_id', $t->id)->where('kind', 'id')->value('created_at');

        $this->actingAs($this->admin())->post(route('admin.teachers.license.photo', $t), ['kind' => 'selfie', 'reason' => 'The photo is blurry'])->assertSessionHas('status');
        $this->assertSame('resend', $t->fresh()->licenseState());
        $this->assertSame('The photo is blurry', app(TeacherLicenseService::class)->note($t->fresh()));
        $this->get(route('admin.approvals', ['tab' => 'photo']))->assertOk()->assertSee($t->user->first_name);

        $this->travel(1)->minutes();
        $this->actingAs($t->user->fresh())->get(route('teacher.dashboard'))->assertSee('One photo needs another try');
        $this->post(route('teacher.license.resend'), ['photo' => $this->photo()])->assertSessionHasNoErrors();

        $this->assertSame('review', $t->fresh()->licenseState());
        $this->assertEquals($idBefore, LicenseDocument::where('teacher_id', $t->id)->where('kind', 'id')->value('created_at'), 'the ID photo was kept');
    }

    public function test_a_rejected_teacher_reads_the_reason_and_sends_the_license_again(): void
    {
        $t = $this->teacher();
        $this->actingAs($t->user)->post(route('teacher.license.submit'), $this->license());
        $this->actingAs($this->admin())->post(route('admin.teachers.reject', $t), ['reason' => 'The card is expired'])->assertSessionHas('status');

        $this->assertSame('rejected', $t->fresh()->licenseState());
        $this->actingAs($t->user->fresh())->get(route('teacher.dashboard'))->assertOk()->assertSee('The card is expired');

        $this->post(route('teacher.license.submit'), $this->license(['license_no' => '7654321']))->assertSessionHasNoErrors();
        $this->assertSame('review', $t->fresh()->licenseState());
        $this->assertSame('Pending', $t->fresh()->status);
    }

    public function test_only_a_license_that_waits_can_be_decided(): void
    {
        $t = $this->teacher();
        $this->actingAs($this->admin());

        $this->post(route('admin.teachers.activate', $t))->assertSessionHasErrors('admin');
        $this->post(route('admin.teachers.license.photo', $t), ['kind' => 'id', 'reason' => 'The photo is blurry'])->assertSessionHasErrors('admin');
        $this->post(route('admin.teachers.reject', $t), ['reason' => 'Duplicate account'])->assertSessionHasErrors('admin');
        $this->assertSame('none', $t->fresh()->licenseState());
    }
}
