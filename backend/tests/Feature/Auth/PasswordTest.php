<?php

namespace Tests\Feature\Auth;

use App\Models\WorkspaceMember;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\ActsAsPanelMember;
use Tests\TestCase;

class PasswordTest extends TestCase
{
    use ActsAsPanelMember, RefreshDatabase;

    private function member(): WorkspaceMember
    {
        return WorkspaceMember::factory()->create(['email' => 'sara@example.com', 'password' => 'old password 123']);
    }

    private function change(array $headers, array $payload = [])
    {
        return $this->putJson('/api/v1/auth/password', [
            'current_password' => 'old password 123',
            'password' => 'new password 456',
            'password_confirmation' => 'new password 456',
            ...$payload,
        ], $headers);
    }

    public function test_it_changes_the_password_and_signs_out_every_other_session(): void
    {
        $member = $this->member();
        $current = $this->panelHeaders($member);
        $other = $this->panelHeaders($member);
        $bystander = $this->panelHeaders(WorkspaceMember::factory()->create());

        $this->change($current)->assertNoContent();

        $this->getJson('/api/v1/auth/me', $current)->assertOk();
        $this->getJson('/api/v1/auth/me', $other)->assertUnauthorized();
        $this->getJson('/api/v1/auth/me', $bystander)->assertOk();

        $this->postJson('/api/v1/auth/login', ['email' => 'sara@example.com', 'password' => 'old password 123'])->assertUnprocessable();
        $this->postJson('/api/v1/auth/login', ['email' => 'sara@example.com', 'password' => 'new password 456'])->assertOk();
    }

    public function test_the_current_password_must_be_right(): void
    {
        $headers = $this->panelHeaders($this->member());

        $this->change($headers, ['current_password' => 'not it'])->assertUnprocessable()->assertJsonValidationErrors('current_password');

        $this->postJson('/api/v1/auth/login', ['email' => 'sara@example.com', 'password' => 'old password 123'])->assertOk();
    }

    public function test_the_new_password_is_validated(): void
    {
        $headers = $this->panelHeaders($this->member());

        $this->change($headers, ['password' => 'short', 'password_confirmation' => 'short'])->assertUnprocessable()->assertJsonValidationErrors('password');
        $this->change($headers, ['password_confirmation' => 'different'])->assertUnprocessable()->assertJsonValidationErrors('password');
        $this->change($headers, ['password' => 'old password 123', 'password_confirmation' => 'old password 123'])->assertUnprocessable()->assertJsonValidationErrors('password');
        $this->change($headers, ['password' => str_repeat('a', 256), 'password_confirmation' => str_repeat('a', 256)])->assertUnprocessable()->assertJsonValidationErrors('password');
    }

    public function test_the_minimum_length_is_configurable(): void
    {
        config(['chat.password_min_length' => 20]);
        $headers = $this->panelHeaders($this->member());

        $this->change($headers)->assertUnprocessable()->assertJsonValidationErrors('password');
    }

    public function test_it_requires_authentication(): void
    {
        $this->putJson('/api/v1/auth/password', [])->assertUnauthorized();
    }

    public function test_guessing_the_current_password_is_rate_limited(): void
    {
        config(['chat.rate_limits.auth_password' => 2]);
        $headers = $this->panelHeaders($this->member());

        $this->change($headers, ['current_password' => 'guess 1'])->assertUnprocessable();
        $this->change($headers, ['current_password' => 'guess 2'])->assertUnprocessable();
        $this->change($headers)->assertStatus(429);
    }
}
