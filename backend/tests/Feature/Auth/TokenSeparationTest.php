<?php

namespace Tests\Feature\Auth;

use App\Models\Conversation;
use App\Models\Site;
use App\Models\Visitor;
use App\Models\WorkspaceMember;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\ActsAsPanelMember;
use Tests\Concerns\InteractsWithWidget;
use Tests\TestCase;

class TokenSeparationTest extends TestCase
{
    use ActsAsPanelMember, InteractsWithWidget, RefreshDatabase;

    public function test_a_visitor_token_is_useless_on_operator_endpoints(): void
    {
        [, $visitor] = $this->visitorWithHeaders();
        $conversation = Conversation::factory()->create();

        foreach (['/api/v1/auth/me', '/api/v1/panel/conversations', "/api/v1/panel/conversations/{$conversation->id}/messages"] as $uri) {
            $this->getJson($uri, $visitor)->assertUnauthorized();
        }
        $this->postJson('/api/v1/auth/logout', [], $visitor)->assertUnauthorized();
    }

    public function test_an_operator_token_is_useless_on_visitor_endpoints(): void
    {
        $token = $this->panelHeaders(WorkspaceMember::factory()->create())['Authorization'];
        $headers = ['Authorization' => $token, 'Origin' => $this->widgetOrigin];

        $this->getJson('/api/v1/widget/conversation', $headers)->assertUnauthorized();
        $this->postJson('/api/v1/widget/messages', ['body' => 'Hi', 'client_message_id' => fake()->uuid()], $headers)->assertUnauthorized();
        $this->patchJson('/api/v1/widget/visitor', ['name' => 'X'], $headers)->assertUnauthorized();
        $this->assertDatabaseCount('messages', 0);
    }

    public function test_only_a_bearer_header_authenticates(): void
    {
        $member = WorkspaceMember::factory()->create();
        $plain = substr($this->panelHeaders($member)['Authorization'], 7);

        $this->getJson('/api/v1/auth/me?access_token='.$plain)->assertUnauthorized();
        $this->getJson('/api/v1/auth/me?token='.$plain)->assertUnauthorized();
        $this->getJson('/api/v1/auth/me', ['Authorization' => 'Basic '.$plain])->assertUnauthorized();
        $this->getJson('/api/v1/auth/me', ['Authorization' => 'Bearer'])->assertUnauthorized();
        $this->getJson('/api/v1/auth/me', ['Authorization' => 'Bearer '.$plain.'x'])->assertUnauthorized();
        $this->getJson('/api/v1/auth/me', ['Authorization' => 'Bearer 1|garbage'])->assertUnauthorized();
        $this->getJson('/api/v1/auth/me', ['Authorization' => "Bearer {$plain}"])->assertOk();
    }

    public function test_an_operator_token_cannot_listen_to_a_visitor_channel(): void
    {
        config([
            'broadcasting.default' => 'reverb',
            'broadcasting.connections.reverb.app_id' => 'test-app',
            'broadcasting.connections.reverb.key' => 'test-key',
            'broadcasting.connections.reverb.secret' => 'test-secret',
        ]);
        require base_path('routes/channels.php');
        [$visitor] = Visitor::issueFor(Site::factory()->create());
        $headers = [...$this->panelHeaders(WorkspaceMember::factory()->create()), 'Origin' => $this->widgetOrigin];

        $this->postJson('/api/v1/broadcasting/auth', [
            'socket_id' => '1234.5678',
            'channel_name' => "private-visitor.{$visitor->id}",
        ], $headers)->assertForbidden();
    }

    public function test_a_revoked_or_expired_operator_token_cannot_listen_to_the_workspace_channel(): void
    {
        config([
            'broadcasting.default' => 'reverb',
            'broadcasting.connections.reverb.app_id' => 'test-app',
            'broadcasting.connections.reverb.key' => 'test-key',
            'broadcasting.connections.reverb.secret' => 'test-secret',
        ]);
        require base_path('routes/channels.php');
        $member = WorkspaceMember::factory()->create();
        $headers = $this->panelHeaders($member);
        $payload = ['socket_id' => '1234.5678', 'channel_name' => "private-workspace.{$member->workspace_id}"];

        $this->postJson('/api/v1/broadcasting/auth', $payload, $headers)->assertOk();

        $member->tokens()->delete();
        $this->postJson('/api/v1/broadcasting/auth', $payload, $headers)->assertForbidden();
    }
}
