<?php

namespace Tests\Feature;

use App\Models\Learner;
use App\Models\Notification;
use App\Models\ParentAccount;
use App\Models\User;
use App\Support\LearnerCode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification as Mails;
use Tests\TestCase;

/**
 * A visitor can write any address they like into the X-Forwarded-For header, and the app believes it
 * (bootstrap/app.php trusts every proxy, because the hosting proxy has no fixed address). So a limit
 * that is counted per address alone can be walked around by changing the header on every try.
 * These pin the second limit, which is counted for the account itself (config/sign_in.php).
 */
class SignInLimitTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
    }

    /** What the app receives when a visitor adds a made-up address in front of the real one. */
    private function pretendingToBe(int $n): array
    {
        return ['X-Forwarded-For' => "198.51.100.{$n}, 203.0.113.7"];
    }

    /** @return array{0: Learner, 1: User} a child and the guardian who is linked to them */
    private function childWithGuardian(): array
    {
        $user = User::create(['first_name' => 'Carla', 'last_name' => 'Domingo', 'email' => 'limit-parent@example.com', 'password' => 'Passw0rd!', 'user_type' => 'Parent']);
        $user->forceFill(['email_verified_at' => now()])->save();
        $kid = Learner::create([
            'learner_code' => LearnerCode::generate(), 'first_name' => 'Mia', 'last_name' => 'Cruz', 'grade_level' => 'Grade 1',
            'pin' => '2580', 'avatar_id' => 'A', 'mastery_level' => 'Beginning', 'reading_rung' => 1,
        ]);
        ParentAccount::create(['user_id' => $user->id])->learners()->attach($kid->id, ['relationship' => 'Mother', 'is_creator' => true, 'linked_at' => now()]);

        return [$kid, $user];
    }

    private function childLogin(string $code, string $pin, int $from)
    {
        return $this->withHeaders($this->pretendingToBe($from))->postJson('/api/learner/login', ['learner_code' => $code, 'pin' => $pin]);
    }

    public function test_a_childs_pin_cannot_be_guessed_by_pretending_to_be_somewhere_else(): void
    {
        [$kid, $guardian] = $this->childWithGuardian();
        $tries = (int) config('sign_in.child.tries', 10);

        for ($i = 1; $i <= $tries; $i++) {
            $this->childLogin($kid->learner_code, '1111', $i)->assertStatus(422);
        }

        // Locked for every address, so even the right PIN waits.
        $locked = $this->childLogin($kid->learner_code, '2580', 99)->assertStatus(422);
        $this->assertStringContainsString('Too many attempts', $locked->json('errors.pin.0'));

        // The guardian is told once, because only they can give a new PIN.
        $this->assertSame(1, Notification::where('recipient_user_id', $guardian->id)->where('type', Notification::TYPE_PIN_LOCKED)->count());

        // A new PIN from the guardian opens the door again.
        $kid->update(['pin' => '3691']);
        $this->childLogin($kid->learner_code, '3691', 100)->assertOk();
    }

    public function test_a_code_that_does_not_exist_locks_the_same_way(): void
    {
        $tries = (int) config('sign_in.child.tries', 10);

        for ($i = 1; $i <= $tries; $i++) {
            $this->childLogin('TB26-00000', '1111', $i)->assertStatus(422);
        }

        $locked = $this->childLogin('TB26-00000', '1111', 99)->assertStatus(422);
        $this->assertStringContainsString('Too many attempts', $locked->json('errors.pin.0'));
    }

    public function test_a_password_cannot_be_guessed_by_pretending_to_be_somewhere_else(): void
    {
        [, $user] = $this->childWithGuardian();
        $tries = (int) config('sign_in.adult.tries', 20);
        $login = fn (string $password, int $from) => $this->withHeaders($this->pretendingToBe($from))
            ->postJson('/api/auth/login', ['email' => $user->email, 'password' => $password]);

        for ($i = 1; $i <= $tries; $i++) {
            $login('not-the-password', $i)->assertStatus(401);
        }

        $locked = $login('Passw0rd!', 99)->assertStatus(429);
        $this->assertStringContainsString('try again in 10 minutes', $locked->json('message'), 'a long wait is said in minutes');
    }

    public function test_one_address_still_locks_after_five_wrong_passwords(): void
    {
        [, $user] = $this->childWithGuardian();

        for ($i = 1; $i <= 5; $i++) {
            $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => 'not-the-password'])->assertStatus(401);
        }

        $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => 'Passw0rd!'])->assertStatus(429);
    }

    public function test_reset_emails_to_one_person_cannot_be_piled_up_by_pretending_to_be_somewhere_else(): void
    {
        Mails::fake();
        [, $user] = $this->childWithGuardian();
        $tries = (int) config('sign_in.reset_email.tries', 5);
        $ask = fn (int $from) => $this->withHeaders($this->pretendingToBe($from))->post('/forgot-password', ['email' => $user->email]);

        for ($i = 1; $i <= $tries; $i++) {
            $ask($i)->assertSessionHasNoErrors();
        }

        $ask(99)->assertSessionHasErrors('email');
        $this->assertStringContainsString('try again in 10 minutes', session('errors')->first('email'));
    }
}
