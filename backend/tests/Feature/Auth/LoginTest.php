<?php

namespace Tests\Feature\Auth;

use App\Enums\WorkspaceRole;
use App\Models\WorkspaceMember;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Hashing\HashManager;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\PersonalAccessToken;
use Tests\TestCase;

class LoginTest extends TestCase
{
    use RefreshDatabase;

    private function member(array $attributes = []): WorkspaceMember
    {
        return WorkspaceMember::factory()->create([
            'email' => 'sara@example.com',
            'password' => 'correct horse battery',
            'role' => WorkspaceRole::Admin,
            ...$attributes,
        ]);
    }

    private function login(array $payload = [], array $headers = [])
    {
        return $this->postJson('/api/v1/auth/login', [
            'email' => 'sara@example.com',
            'password' => 'correct horse battery',
            ...$payload,
        ], $headers);
    }

    public function test_it_issues_a_bearer_token_that_works(): void
    {
        $member = $this->member();

        $response = $this->login()->assertOk()->assertJsonPath('data.token_type', 'Bearer')
            ->assertJsonPath('data.member', [
                'id' => $member->id,
                'name' => $member->name,
                'email' => 'sara@example.com',
                'role' => 'admin',
                'workspace_id' => $member->workspace_id,
            ]);

        $this->assertStringNotContainsString('password', $response->getContent());

        $this->getJson('/api/v1/auth/me', ['Authorization' => 'Bearer '.$response->json('data.token')])
            ->assertOk()
            ->assertJsonPath('data.id', $member->id);
    }

    public function test_the_token_is_stored_hashed_and_expires_after_the_configured_days(): void
    {
        $this->member();
        $this->freezeTime();

        $plain = $this->login()->assertOk()->json('data.token');

        $this->assertDatabaseMissing('personal_access_tokens', ['token' => $plain]);
        $token = PersonalAccessToken::sole();
        $this->assertSame(64, strlen($token->token));
        // The column stores whole seconds.
        $this->assertEquals(now()->addDays(7)->startOfSecond(), $token->expires_at);
        $this->assertSame(['*'], $token->abilities);
    }

    public function test_the_token_stops_working_after_it_expires(): void
    {
        $this->member();
        $headers = ['Authorization' => 'Bearer '.$this->login()->json('data.token')];

        $this->travel(6)->days();
        $this->getJson('/api/v1/auth/me', $headers)->assertOk();

        $this->travel(2)->days();
        $this->getJson('/api/v1/auth/me', $headers)->assertUnauthorized();
    }

    public function test_the_token_lifetime_is_configurable(): void
    {
        $this->member();
        config(['chat.panel_token_ttl_days' => 1]);
        $headers = ['Authorization' => 'Bearer '.$this->login()->json('data.token')];

        $this->travel(2)->days();

        $this->getJson('/api/v1/auth/me', $headers)->assertUnauthorized();
    }

    public function test_the_email_is_case_insensitive(): void
    {
        $this->member();

        $this->login(['email' => 'SARA@Example.COM'])->assertOk();
    }

    public function test_a_wrong_password_and_an_unknown_email_are_indistinguishable(): void
    {
        $this->member();

        $wrongPassword = $this->login(['password' => 'nope nope nope'])->assertUnprocessable();
        $unknownEmail = $this->login(['email' => 'nobody@example.com'])->assertUnprocessable();

        $this->assertSame($wrongPassword->json(), $unknownEmail->json());
        $this->assertSame(['email' => ['These credentials do not match our records.']], $wrongPassword->json('errors'));
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_the_same_password_work_is_done_whether_or_not_the_email_exists(): void
    {
        $this->member();

        // Hashing dominates the cost of a login, so doing it exactly once in both cases is what
        // keeps the response time from revealing which emails exist.
        $counter = new class($this->app) extends HashManager
        {
            public int $checks = 0;

            public function check($value, $hashedValue, array $options = []): bool
            {
                $this->checks++;

                return parent::check($value, $hashedValue, $options);
            }
        };
        Hash::swap($counter);

        $this->login(['password' => 'wrong'])->assertUnprocessable();
        $this->assertSame(1, $counter->checks, 'known email, wrong password');

        $this->login(['email' => 'nobody@example.com', 'password' => 'wrong'])->assertUnprocessable();
        $this->assertSame(2, $counter->checks, 'unknown email must cost the same');
    }

    public function test_it_validates_the_input_without_erroring_on_odd_types(): void
    {
        $this->login(['email' => '', 'password' => ''])->assertUnprocessable()->assertJsonValidationErrors(['email', 'password']);
        $this->login(['email' => ['a@b.c']])->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->login(['password' => ['x']])->assertUnprocessable()->assertJsonValidationErrors('password');
        $this->login(['password' => str_repeat('a', 256)])->assertUnprocessable()->assertJsonValidationErrors('password');
        $this->login(['device_name' => str_repeat('a', 51)])->assertUnprocessable()->assertJsonValidationErrors('device_name');
    }

    public function test_each_login_gets_its_own_token_labelled_with_the_device(): void
    {
        $member = $this->member();

        $this->login(['device_name' => 'Office laptop'])->assertOk();
        $this->login()->assertOk();

        $this->assertSame(['Office laptop', 'panel'], $member->tokens()->orderBy('id')->pluck('name')->all());
    }

    public function test_an_old_password_hash_is_upgraded_on_login(): void
    {
        $member = $this->member();
        DB::table('workspace_members')->where('id', $member->id)->update([
            'password' => Hash::make('correct horse battery', ['rounds' => 4]),
        ]);
        // The hasher reads its cost once, when it is first used, so raise it on the instance.
        Hash::driver('bcrypt')->setRounds(6);
        $this->assertTrue(Hash::needsRehash($member->fresh()->password));

        $this->login()->assertOk();

        $this->assertFalse(Hash::needsRehash($member->fresh()->password));
        $this->assertSame(6, password_get_info($member->fresh()->password)['options']['cost']);
        $this->assertTrue(Hash::check('correct horse battery', $member->fresh()->password));
    }

    public function test_login_attempts_are_limited_per_email_and_ip(): void
    {
        $this->member();
        config(['chat.rate_limits.auth_login_email_ip' => 2, 'chat.rate_limits.auth_login_ip' => 100]);

        $this->login(['password' => 'wrong 1'])->assertUnprocessable();
        $this->login(['password' => 'wrong 2'])->assertUnprocessable();
        $this->login()->assertStatus(429)->assertHeader('Retry-After');

        // Another email from the same IP is not affected by this email's budget.
        $this->login(['email' => 'other@example.com'])->assertUnprocessable();
    }

    public function test_login_attempts_are_limited_per_ip_across_emails(): void
    {
        config(['chat.rate_limits.auth_login_email_ip' => 100, 'chat.rate_limits.auth_login_ip' => 3]);

        foreach (['a', 'b', 'c'] as $name) {
            $this->login(['email' => "{$name}@example.com"])->assertUnprocessable();
        }

        $this->login(['email' => 'd@example.com'])->assertStatus(429);
        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.9'])
            ->postJson('/api/v1/auth/login', ['email' => 'd@example.com', 'password' => 'x'])
            ->assertUnprocessable();
    }
}
