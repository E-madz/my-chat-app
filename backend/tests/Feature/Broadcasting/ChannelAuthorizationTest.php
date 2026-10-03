<?php

namespace Tests\Feature\Broadcasting;

use App\Models\Site;
use App\Models\Visitor;
use App\Models\WorkspaceMember;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\ActsAsPanelMember;
use Tests\Concerns\InteractsWithWidget;
use Tests\TestCase;

class ChannelAuthorizationTest extends TestCase
{
    use ActsAsPanelMember, InteractsWithWidget, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'broadcasting.default' => 'reverb',
            'broadcasting.connections.reverb.app_id' => 'test-app',
            'broadcasting.connections.reverb.key' => 'test-key',
            'broadcasting.connections.reverb.secret' => 'test-secret',
        ]);

        // Channels were registered on the default driver at boot (null in tests);
        // register them again on the reverb driver this test authorizes against.
        require base_path('routes/channels.php');
    }

    /** @param array<string, string> $headers */
    private function authorizeChannel(string $channel, array $headers = [])
    {
        return $this->postJson('/api/v1/broadcasting/auth', [
            'socket_id' => '1234.5678',
            'channel_name' => "private-{$channel}",
        ], $headers);
    }

    public function test_a_member_can_listen_to_their_own_workspace(): void
    {
        $member = WorkspaceMember::factory()->create();

        $this->authorizeChannel("workspace.{$member->workspace_id}", $this->panelHeaders($member))
            ->assertOk()
            ->assertJsonStructure(['auth']);
    }

    public function test_a_member_cannot_listen_to_another_workspace(): void
    {
        $member = WorkspaceMember::factory()->create();
        $other = WorkspaceMember::factory()->create();

        $this->authorizeChannel("workspace.{$other->workspace_id}", $this->panelHeaders($member))->assertForbidden();
    }

    public function test_a_visitor_can_listen_to_their_own_channel(): void
    {
        [$visitor, $token] = Visitor::issueFor(Site::factory()->create());

        $this->authorizeChannel("visitor.{$visitor->id}", $this->widgetHeaders($token))
            ->assertOk()
            ->assertJsonStructure(['auth']);
    }

    public function test_a_visitor_cannot_listen_to_another_visitor_or_to_a_workspace(): void
    {
        $site = Site::factory()->create();
        [, $token] = Visitor::issueFor($site);
        [$other] = Visitor::issueFor($site);
        $headers = $this->widgetHeaders($token);

        $this->authorizeChannel("visitor.{$other->id}", $headers)->assertForbidden();
        $this->authorizeChannel("workspace.{$site->workspace_id}", $headers)->assertForbidden();
    }

    public function test_a_visitor_cannot_listen_from_an_origin_their_site_does_not_allow(): void
    {
        [$visitor, $token] = Visitor::issueFor(Site::factory()->create());

        $this->authorizeChannel("visitor.{$visitor->id}", $this->widgetHeaders($token, 'https://evil.test'))->assertForbidden();
        $this->authorizeChannel("visitor.{$visitor->id}", ['Authorization' => "Bearer {$token}"])->assertForbidden();
    }

    public function test_a_visitor_with_an_expired_token_cannot_listen(): void
    {
        [$visitor, $token] = Visitor::issueFor(Site::factory()->create());
        $visitor->forceFill(['last_seen_at' => now()->subDays(31)])->save();

        $this->authorizeChannel("visitor.{$visitor->id}", $this->widgetHeaders($token))->assertForbidden();
    }

    public function test_anonymous_requests_are_rejected(): void
    {
        $member = WorkspaceMember::factory()->create();
        config(['chat.panel_dev_token' => 'test-panel-token']);

        $this->authorizeChannel("workspace.{$member->workspace_id}")->assertForbidden();
        $this->authorizeChannel("workspace.{$member->workspace_id}", ['Authorization' => 'Bearer wrong'])->assertForbidden();
    }
}
