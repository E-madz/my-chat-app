<?php

namespace Tests\Feature\Auth;

use App\Models\WorkspaceMember;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\PersonalAccessToken;
use Tests\Concerns\ActsAsPanelMember;
use Tests\TestCase;

class TokenLifecycleTest extends TestCase
{
    use ActsAsPanelMember, RefreshDatabase;

    public function test_deleting_a_member_revokes_their_tokens_and_only_theirs(): void
    {
        $leaver = WorkspaceMember::factory()->create();
        $stayer = WorkspaceMember::factory()->create();
        $leaverHeaders = $this->panelHeaders($leaver);
        $this->panelHeaders($leaver);
        $stayerHeaders = $this->panelHeaders($stayer);

        $leaver->delete();

        $this->assertSame(1, PersonalAccessToken::count());
        $this->getJson('/api/v1/auth/me', $leaverHeaders)->assertUnauthorized();
        $this->getJson('/api/v1/auth/me', $stayerHeaders)->assertOk();
    }

    public function test_expired_tokens_are_pruned_by_the_scheduler(): void
    {
        $member = WorkspaceMember::factory()->create();
        $member->createToken('old', ['*'], now()->subDays(3));
        $member->createToken('fresh', ['*'], now()->addDay());

        $this->artisan('sanctum:prune-expired', ['--hours' => 24])->assertSuccessful();

        $this->assertSame(['fresh'], PersonalAccessToken::pluck('name')->all());
        $this->artisan('schedule:list')->expectsOutputToContain('sanctum:prune-expired')->assertSuccessful();
    }
}
