<?php

namespace Tests\Feature\Auth;

use App\Models\WorkspaceMember;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\ActsAsPanelMember;
use Tests\TestCase;

class LogoutTest extends TestCase
{
    use ActsAsPanelMember, RefreshDatabase;

    public function test_logout_revokes_only_the_token_used(): void
    {
        $member = WorkspaceMember::factory()->create();
        $laptop = $this->panelHeaders($member);
        $phone = $this->panelHeaders($member);

        $this->postJson('/api/v1/auth/logout', [], $laptop)->assertNoContent();

        $this->getJson('/api/v1/auth/me', $laptop)->assertUnauthorized();
        $this->getJson('/api/v1/auth/me', $phone)->assertOk();
        $this->assertDatabaseCount('personal_access_tokens', 1);
    }

    public function test_logging_out_twice_is_refused_the_second_time(): void
    {
        $headers = $this->panelHeaders(WorkspaceMember::factory()->create());

        $this->postJson('/api/v1/auth/logout', [], $headers)->assertNoContent();
        $this->postJson('/api/v1/auth/logout', [], $headers)->assertUnauthorized();
    }

    public function test_logout_requires_authentication(): void
    {
        $this->postJson('/api/v1/auth/logout')->assertUnauthorized();
    }
}
