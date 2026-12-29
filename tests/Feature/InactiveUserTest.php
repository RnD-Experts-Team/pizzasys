<?php

namespace Tests\Feature;

use App\Models\Otp;
use App\Models\ServiceClient;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** A terminated user (active = false) has no way in: not by password, reset, impersonation or an old token. */
class InactiveUserTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create(['password' => 'old-password']);
    }

    private function login(string $password)
    {
        return $this->postJson('/api/v1/auth/login', ['email' => $this->user->email, 'password' => $password]);
    }

    private function terminate(): void
    {
        User::whereKey($this->user->id)->update(['active' => false]);
    }

    public function test_they_cannot_sign_in(): void
    {
        $this->login('old-password')->assertOk();
        $this->terminate();
        $this->login('old-password')->assertUnauthorized()->assertJsonPath('message', 'Account is inactive');
    }

    public function test_resetting_the_password_does_not_let_them_back_in(): void
    {
        $this->terminate();
        Otp::create(['email' => $this->user->email, 'otp' => '123456', 'type' => 'password_reset', 'expires_at' => now()->addMinutes(5)]);

        $this->postJson('/api/v1/auth/reset-password', [
            'email' => $this->user->email, 'otp' => '123456', 'password' => 'new-Password-1', 'password_confirmation' => 'new-Password-1',
        ]);

        $this->login('new-Password-1')->assertUnauthorized();
        $this->assertSame(0, $this->user->tokens()->count());
    }

    public function test_a_token_they_still_hold_is_refused_here_and_for_the_other_services(): void
    {
        $token = $this->user->createToken('auth-token')->plainTextToken;
        config(['cache.stores.redis.driver' => 'array']);
        ['plain' => $plain, 'hash' => $hash] = ServiceClient::generateToken();
        ServiceClient::create(['name' => 'Data', 'token_hash' => $hash, 'is_active' => true]);
        $verify = fn () => $this->withHeader('Authorization', 'Bearer '.$plain)
            ->postJson('/api/v1/auth/token-verify', ['service' => 'Data', 'token' => $token, 'method' => 'GET', 'path' => '/x']);

        $verify()->assertOk()->assertJsonPath('active', true);
        $this->terminate();
        $verify()->assertOk()->assertExactJson(['active' => false]);

        $this->app['auth']->forgetGuards();
        $this->withHeader('Authorization', 'Bearer '.$token)->getJson('/api/v1/auth/me')->assertUnauthorized();
    }

    public function test_nobody_can_impersonate_them(): void
    {
        $this->terminate();
        $this->expectExceptionMessage('Account is inactive');
        app(\App\Services\V1\Auth\AuthService::class)->impersonate($this->user->fresh(), User::factory()->create());
    }
}
