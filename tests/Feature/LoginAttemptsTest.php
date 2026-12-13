<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class LoginAttemptsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        if (config('database.default') !== 'pgsql' || config('database.connections.pgsql.database') !== 'appcare_test') {
            $this->fail('Tests require appcare_test PostgreSQL database.');
        }
        Cache::clear();
    }

    private function user(): User
    {
        return User::create(['name' => 'Login Test', 'email' => 'login-test@example.test', 'password' => Hash::make('correct-password'), 'role' => 'support']);
    }

    private function login(string $email = 'login-test@example.test', string $password = 'wrong-password')
    {
        return $this->postJson('/spa/login', ['email' => $email, 'password' => $password]);
    }

    public function test_staged_lockouts_status_and_success_reset(): void
    {
        $this->user();
        foreach ([600, 1800, 3600, 3600] as $duration) {
            for ($attempt = 1; $attempt < 5; $attempt++) {
                $this->login(' LOGIN-TEST@EXAMPLE.TEST ')->assertUnauthorized()->assertJsonPath('message', 'Incorrect email or password.');
            }
            $response = $this->login();
            $response->assertStatus(429)->assertJsonPath('retry_after', $duration);
            $this->assertNotNull($response->json('locked_until'));
            $this->assertSame((string) $duration, $response->headers->get('Retry-After'));
            $this->getJson('/spa/login/status?email=LOGIN-TEST@example.test')->assertOk()->assertJsonPath('retry_after', $duration);
            $this->login('login-test@example.test', 'correct-password')->assertStatus(429);
            $this->travel($duration)->seconds();
        }

        $this->login('login-test@example.test', 'correct-password')->assertOk();
        $this->login()->assertUnauthorized();
        $this->getJson('/spa/login/status?email=login-test@example.test')->assertJsonPath('retry_after', 0);
    }

    public function test_ip_limit_spans_multiple_unknown_emails(): void
    {
        for ($attempt = 1; $attempt < 25; $attempt++) {
            $this->login("unknown{$attempt}@example.test")->assertUnauthorized();
        }
        $this->login('another@example.test')->assertStatus(429)->assertJsonPath('retry_after', 600);
        $this->login('fresh@example.test')->assertStatus(429);
        $this->getJson('/spa/login/status')->assertJsonPath('retry_after', 600);
    }
}
