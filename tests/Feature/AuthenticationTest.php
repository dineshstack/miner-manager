<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Fortify\Contracts\TwoFactorAuthenticationProvider;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

/**
 * Registration, login and TOTP two-factor authentication (Laravel Fortify).
 */
class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_user_can_register_and_is_logged_in(): void
    {
        $this->post('/register', [
            'name' => 'Dana Miner',
            'email' => 'dana@example.com',
            'password' => 'correct-horse-battery-staple',
            'password_confirmation' => 'correct-horse-battery-staple',
        ])->assertRedirect('/miners');

        $this->assertAuthenticated();
        $this->assertDatabaseHas('users', ['email' => 'dana@example.com']);
    }

    public function test_a_user_without_two_factor_can_log_in_with_a_password(): void
    {
        $user = User::factory()->create();

        $this->post('/login', ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect('/miners');

        $this->assertAuthenticatedAs($user);
    }

    public function test_a_password_alone_does_not_log_in_a_user_with_two_factor(): void
    {
        [$user] = $this->userWithTwoFactor();

        $this->post('/login', ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect('/two-factor-challenge');

        $this->assertGuest();
    }

    public function test_a_valid_totp_code_completes_the_login(): void
    {
        [$user, $secret] = $this->userWithTwoFactor();
        $code = app(Google2FA::class)->getCurrentOtp($secret);

        $this->withSession(['login.id' => $user->id, 'login.remember' => false])
            ->post('/two-factor-challenge', ['code' => $code])
            ->assertRedirect('/miners');

        $this->assertAuthenticatedAs($user);
    }

    public function test_a_wrong_totp_code_is_rejected(): void
    {
        [$user, $secret] = $this->userWithTwoFactor();
        $valid = (int) app(Google2FA::class)->getCurrentOtp($secret);
        $wrong = str_pad((string) (($valid + 500000) % 1000000), 6, '0', STR_PAD_LEFT);

        $this->withSession(['login.id' => $user->id, 'login.remember' => false])
            ->post('/two-factor-challenge', ['code' => $wrong])
            ->assertRedirect('/two-factor-challenge')
            ->assertSessionHasErrors('code');

        $this->assertGuest();
    }

    public function test_a_recovery_code_works_once(): void
    {
        [$user] = $this->userWithTwoFactor();

        $this->withSession(['login.id' => $user->id, 'login.remember' => false])
            ->post('/two-factor-challenge', ['recovery_code' => 'recovery-code-one'])
            ->assertRedirect('/miners');

        $this->assertAuthenticatedAs($user);
        $this->assertNotContains('recovery-code-one', $user->fresh()->recoveryCodes());
    }

    public function test_the_profile_page_needs_a_recently_confirmed_password(): void
    {
        $user = User::factory()->create();

        // It shows the 2FA setup key and recovery codes, so a session alone is not enough.
        $this->actingAs($user)
            ->get(route('profile.show'))
            ->assertRedirect(route('password.confirm'));

        $this->actingAs($user)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->get(route('profile.show'))
            ->assertOk();
    }

    /**
     * @return array{0: User, 1: string}
     */
    private function userWithTwoFactor(): array
    {
        $secret = app(TwoFactorAuthenticationProvider::class)->generateSecretKey();

        $user = User::factory()->create();
        $user->forceFill([
            'two_factor_secret' => encrypt($secret),
            'two_factor_recovery_codes' => encrypt(json_encode(['recovery-code-one', 'recovery-code-two'])),
            'two_factor_confirmed_at' => now(),
        ])->save();

        return [$user, $secret];
    }
}
