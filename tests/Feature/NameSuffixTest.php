<?php

namespace Tests\Feature;

use App\Models\Learner;
use App\Models\ParentAccount;
use App\Models\User;
use App\Support\NameSuffix;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * "Jr.", "Sr.", "II" and the like on a name. They are kept at the end of the last name, so every screen that shows a name shows them;
 * the sign up, add child and profile forms offer them in their own box.
 */
class NameSuffixTest extends TestCase
{
    use RefreshDatabase;

    private function teacherForm(array $o = []): array
    {
        return $o + [
            'first_name' => 'Juan', 'last_name' => 'Reyes', 'email' => 'juan@example.com', 'password' => 'Passw0rd!', 'password_confirmation' => 'Passw0rd!',
            'school_name' => 'Rizal ES', 'grades_mode' => 'single', 'grades_handled' => ['Grade 2'], 'accepts_terms' => '1',
        ];
    }

    private function parentForm(array $o = []): array
    {
        return $o + [
            'first_name' => 'Pedro', 'last_name' => 'Cruz', 'email' => 'pedro@example.com', 'password' => 'Passw0rd!', 'password_confirmation' => 'Passw0rd!',
            'accepts_terms' => '1',
        ];
    }

    private function childForm(array $o = []): array
    {
        return $o + [
            'first_name' => 'Ben', 'last_name' => 'Santos', 'grade_level' => 'Grade 1', 'avatar_id' => '🐰', 'pin' => '2580', 'pin_confirmation' => '2580', 'parent_consent' => '1',
        ];
    }

    private function parentUser(string $lastName = 'Cruz'): User
    {
        $u = User::create(['first_name' => 'Pat', 'last_name' => $lastName, 'email' => 'pat@example.com', 'password' => 'Passw0rd!', 'user_type' => 'Parent']);
        $u->forceFill(['email_verified_at' => now()])->save();
        ParentAccount::create(['user_id' => $u->id]);

        return $u;
    }

    private function lastName(string $email): ?string
    {
        return User::where('email', $email)->value('last_name');
    }

    public function test_a_suffix_is_split_off_and_put_back(): void
    {
        $this->assertSame(['Cruz', 'Jr.'], NameSuffix::split('Cruz Jr.'));
        $this->assertSame(['Cruz', 'Jr.'], NameSuffix::split('Cruz, jr'));
        $this->assertSame(['Dela Cruz', 'III'], NameSuffix::split('Dela Cruz iii'));
        $this->assertSame(['Dela Cruz', null], NameSuffix::split('Dela Cruz'));
        $this->assertSame(['Junior', null], NameSuffix::split('Junior'));

        $this->assertSame('Cruz Sr.', NameSuffix::join('Cruz', 'Sr.'));
        $this->assertSame('Cruz Jr.', NameSuffix::join('Cruz Sr.', 'Jr.'), 'the chosen one replaces a typed one');
        $this->assertSame('Cruz Jr.', NameSuffix::join('Cruz jr', null), 'a typed one is kept and tidied');
        $this->assertSame('Cruz', NameSuffix::join('Cruz', ''));
    }

    public function test_a_teacher_signs_up_with_a_suffix_on_the_website_and_the_phone(): void
    {
        Notification::fake();

        $this->post(route('register.teacher.submit'), $this->teacherForm(['suffix' => 'Jr.']))->assertSessionHasNoErrors();
        $this->assertSame('Reyes Jr.', $this->lastName('juan@example.com'));

        $this->postJson('/api/auth/register/teacher', $this->teacherForm(['email' => 'two@example.com', 'suffix' => 'III']))->assertCreated();
        $this->assertSame('Reyes III', $this->lastName('two@example.com'));
    }

    public function test_a_parent_signs_up_with_or_without_a_suffix(): void
    {
        Notification::fake();

        $this->post(route('register.parent.submit'), $this->parentForm(['suffix' => 'Sr.']))->assertSessionHasNoErrors();
        $this->assertSame('Cruz Sr.', $this->lastName('pedro@example.com'));

        $this->postJson('/api/auth/register/parent', $this->parentForm(['email' => 'plain@example.com']))->assertCreated();
        $this->assertSame('Cruz', $this->lastName('plain@example.com'));
    }

    public function test_only_the_listed_suffixes_are_accepted(): void
    {
        Notification::fake();

        $this->postJson('/api/auth/register/parent', $this->parentForm(['suffix' => 'PhD']))->assertStatus(422)->assertJsonValidationErrors('suffix');
        $this->assertDatabaseCount('users', 0);
    }

    public function test_a_very_long_last_name_still_fits_the_database_with_its_suffix(): void
    {
        Notification::fake();

        // The column holds 255 characters, so the name itself has to leave room for " III".
        $this->postJson('/api/auth/register/parent', $this->parentForm(['last_name' => str_repeat('a', 252), 'suffix' => 'III']))
            ->assertStatus(422)->assertJsonValidationErrors('last_name');
        $this->postJson('/api/auth/register/teacher', $this->teacherForm(['last_name' => str_repeat('a', 252), 'suffix' => 'III']))
            ->assertStatus(422)->assertJsonValidationErrors('last_name');

        $user = $this->parentUser();
        $this->withToken($user->createToken('t')->plainTextToken)->putJson('/api/auth/profile', ['first_name' => 'Pat', 'last_name' => str_repeat('a', 252), 'suffix' => 'III'])
            ->assertStatus(422)->assertJsonValidationErrors('last_name');
    }

    public function test_a_child_can_have_a_suffix_chosen_or_typed(): void
    {
        $user = $this->parentUser();
        $token = $user->createToken('t')->plainTextToken;

        $this->withToken($token)->postJson('/api/parent/children', $this->childForm(['suffix' => 'Jr.']))->assertCreated();
        $this->actingAs($user)->post(route('parent.children.store'), $this->childForm(['first_name' => 'Ana', 'last_name' => 'Santos jr.']))->assertOk();

        $this->assertSame(['Santos Jr.', 'Santos Jr.'], Learner::orderBy('id')->pluck('last_name')->all());
    }

    public function test_the_profile_shows_the_suffix_in_its_own_box_and_can_remove_it(): void
    {
        $user = $this->parentUser('Cruz Jr.');

        $this->actingAs($user)->get(route('parent.profile.edit'))->assertOk()
            ->assertSee('name="last_name" id="last_name" value="Cruz"', false)
            ->assertSee('<option value="Jr." selected', false);

        $this->actingAs($user)->put(route('profile.update'), ['first_name' => 'Pat', 'last_name' => 'Cruz', 'suffix' => ''])->assertSessionHasNoErrors();
        $this->assertSame('Cruz', $user->fresh()->last_name);
    }

    public function test_an_older_phone_app_keeps_the_suffix_when_it_saves_the_profile(): void
    {
        $user = $this->parentUser('Cruz Jr.');
        $token = $user->createToken('t')->plainTextToken;

        // It knows nothing about a suffix: it shows the whole last name in its box and sends it back.
        $this->withToken($token)->putJson('/api/auth/profile', ['first_name' => 'Patricia', 'last_name' => 'Cruz Jr.'])->assertOk()
            ->assertJsonPath('account.lastName', 'Cruz Jr.')->assertJsonPath('account.suffix', 'Jr.')->assertJsonPath('account.surname', 'Cruz');

        $this->assertSame('Cruz Jr.', $user->fresh()->last_name);
    }
}
