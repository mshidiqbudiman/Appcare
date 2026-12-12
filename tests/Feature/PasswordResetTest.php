<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\PasswordResetCode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        if (config('database.default') !== 'pgsql' || config('database.connections.pgsql.database') !== 'appcare_test') {
            $this->fail('Tests require appcare_test PostgreSQL database.');
        }
        config(['mail.default' => 'array']);
        Notification::fake();
    }

    private function code(User $user): string
    {
        $this->postJson('/spa/forgot-password', ['email' => $user->email])->assertOk();
        Notification::assertSentTo($user, PasswordResetCode::class);
        return Notification::sent($user, PasswordResetCode::class)->last()->toMail($user)->viewData['code'];
    }

    public function test_known_and_unknown_email_receive_generic_response_without_exposing_code(): void
    {
        $user = User::factory()->create();
        $known = $this->postJson('/spa/forgot-password', ['email' => $user->email])->assertOk();
        $unknown = $this->postJson('/spa/forgot-password', ['email' => 'unknown@example.test'])->assertOk();
        $this->assertSame($known->json('message'), $unknown->json('message'));
        $this->assertArrayNotHasKey('code', $known->json());
        Notification::assertCount(1);
        $message = Notification::sent($user, PasswordResetCode::class)->first()->toMail($user);
        $this->assertSame('AppCare - Password Reset Verification Code', $message->subject);
        $this->assertMatchesRegularExpression('/^[0-9]{6}$/', $message->viewData['code']);
        $this->assertNotNull(DB::table('password_reset_otps')->where('email', $user->email)->value('code_hash'));
    }

    public function test_verified_code_allows_one_password_reset_and_new_login(): void
    {
        $user = User::factory()->create(['password' => 'old-test-password']);
        $code = $this->code($user);
        $this->postJson('/spa/password-reset/verify', ['code' => $code])->assertOk();
        $this->postJson('/spa/password-reset/verify', ['code' => $code])->assertUnprocessable();
        $this->getJson('/spa/password-reset/status')->assertOk()->assertJsonPath('verified', true);
        $this->postJson('/spa/reset-password', ['password' => 'new-test-password', 'password_confirmation' => 'new-test-password'])->assertOk();
        $this->postJson('/spa/reset-password', ['password' => 'another-test-password', 'password_confirmation' => 'another-test-password'])->assertForbidden();
        $this->postJson('/spa/login', ['email' => $user->email, 'password' => 'old-test-password'])->assertUnauthorized();
        $this->postJson('/spa/login', ['email' => $user->email, 'password' => 'new-test-password'])->assertOk();
    }

    public function test_wrong_expired_and_used_codes_are_rejected(): void
    {
        $user = User::factory()->create();
        $code = $this->code($user);
        $this->postJson('/spa/password-reset/verify', ['code' => $code === '000000' ? '000001' : '000000'])->assertUnprocessable()
            ->assertJsonPath('message', 'Incorrect verification code.');
        $this->travel(6)->minutes();
        $this->postJson('/spa/password-reset/verify', ['code' => $code])->assertUnprocessable()
            ->assertJsonPath('message', 'Your verification code has expired.');
        $this->getJson('/spa/password-reset/status')->assertOk()->assertJsonPath('verified', false);
    }

    public function test_cooldown_resend_limit_and_old_code_invalidation_survive_refresh(): void
    {
        $user = User::factory()->create();
        $old = $this->code($user);
        $this->getJson('/spa/password-reset/status')->assertOk()->assertJsonStructure(['resend_available_at', 'expires_at']);
        $this->postJson('/spa/forgot-password', ['email' => $user->email])->assertStatus(429);
        $this->travel(61)->seconds();
        $new = $this->code($user);
        $this->postJson('/spa/password-reset/verify', ['code' => $old])->assertUnprocessable();
        $this->travel(61)->seconds();
        $this->code($user);
        $this->travel(61)->seconds();
        $this->code($user);
        $this->travel(61)->seconds();
        $this->postJson('/spa/forgot-password', ['email' => $user->email])->assertStatus(429);
        $this->assertNotSame($old, $new);
    }

    public function test_attempt_limit_and_direct_reset_are_rejected_without_blocking_login(): void
    {
        $user = User::factory()->create(['password' => 'old-test-password']);
        $code = $this->code($user);
        $this->postJson('/spa/reset-password', ['password' => 'new-test-password', 'password_confirmation' => 'new-test-password'])->assertForbidden();
        $this->getJson('/api/user')->assertUnauthorized();
        $wrong = $code === '000000' ? '000001' : '000000';
        for ($attempt = 1; $attempt <= 4; $attempt++) $this->postJson('/spa/password-reset/verify', ['code' => $wrong])->assertUnprocessable();
        $this->postJson('/spa/password-reset/verify', ['code' => $wrong])->assertStatus(429);
        $this->postJson('/spa/password-reset/verify', ['code' => $code])->assertStatus(429);
        $this->postJson('/spa/login', ['email' => $user->email, 'password' => 'old-test-password'])->assertOk();
    }

    public function test_authorization_expires_and_confirmation_is_required(): void
    {
        $user = User::factory()->create();
        $code = $this->code($user);
        $this->postJson('/spa/password-reset/verify', ['code' => $code])->assertOk();
        $this->postJson('/spa/reset-password', ['password' => 'new-test-password', 'password_confirmation' => 'different-password'])->assertUnprocessable()->assertJsonValidationErrors('password');
        $this->travel(11)->minutes();
        $this->postJson('/spa/reset-password', ['password' => 'new-test-password', 'password_confirmation' => 'new-test-password'])->assertForbidden();
    }

    public function test_mailer_failure_is_reported_without_sending_or_logging_code(): void
    {
        $user = User::factory()->create();
        config(['mail.default' => 'log']);
        $known = $this->postJson('/spa/forgot-password', ['email' => $user->email])->assertStatus(503);
        $unknown = $this->postJson('/spa/forgot-password', ['email' => 'unknown@example.test'])->assertStatus(503);
        $this->assertSame($known->json(), $unknown->json());
        Notification::assertNothingSent();
        config(['mail.default' => 'failover']);
        $this->postJson('/spa/forgot-password', ['email' => $user->email])->assertStatus(503);
    }
}
