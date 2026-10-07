<?php

namespace Tests\Feature\Auth;

use App\Enums\WorkspaceRole;
use App\Models\WorkspaceMember;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\ActsAsPanelMember;
use Tests\TestCase;

class MeTest extends TestCase
{
    use ActsAsPanelMember, RefreshDatabase;

    public function test_it_requires_authentication(): void
    {
        $this->getJson('/api/v1/auth/me')->assertUnauthorized();
    }

    public function test_it_returns_the_member_and_their_workspace(): void
    {
        $member = WorkspaceMember::factory()->create(['role' => WorkspaceRole::Admin]);

        $this->getJson('/api/v1/auth/me', $this->panelHeaders($member))
            ->assertOk()
            ->assertExactJson(['data' => [
                'id' => $member->id,
                'name' => $member->name,
                'email' => $member->email,
                'role' => 'admin',
                'workspace_id' => $member->workspace_id,
            ]]);
    }
}
