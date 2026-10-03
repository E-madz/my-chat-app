<?php

namespace Tests\Feature\Panel;

use App\Models\Conversation;
use App\Models\Message;
use App\Models\Site;
use App\Models\Visitor;
use App\Models\WorkspaceMember;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\ActsAsPanelMember;
use Tests\TestCase;

class ConversationTest extends TestCase
{
    use ActsAsPanelMember, RefreshDatabase;

    public function test_it_requires_authentication(): void
    {
        $this->getJson('/api/v1/panel/conversations')->assertUnauthorized();
        $this->getJson('/api/v1/panel/conversations', ['Authorization' => 'Bearer wrong'])->assertUnauthorized();
    }

    public function test_it_fails_closed_when_no_dev_token_is_configured(): void
    {
        $member = WorkspaceMember::factory()->create();
        config(['chat.panel_dev_token' => '', 'chat.panel_dev_member_email' => $member->email]);

        $this->getJson('/api/v1/panel/conversations', ['Authorization' => 'Bearer '])->assertUnauthorized();
        $this->getJson('/api/v1/panel/conversations', ['Authorization' => 'Bearer null'])->assertUnauthorized();
    }

    public function test_it_lists_only_the_workspaces_conversations_newest_first(): void
    {
        $member = WorkspaceMember::factory()->create();
        $older = Conversation::factory()->create(['workspace_id' => $member->workspace_id, 'last_message_at' => now()->subHour()]);
        $newer = Conversation::factory()->create(['workspace_id' => $member->workspace_id, 'last_message_at' => now()]);
        Message::factory()->create(['conversation_id' => $newer->id, 'body' => 'Latest words']);
        Conversation::factory()->create(); // another workspace

        $response = $this->getJson('/api/v1/panel/conversations', $this->panelHeaders($member))->assertOk();

        $this->assertSame([$newer->id, $older->id], array_column($response->json('data'), 'id'));
        $this->assertSame('Latest words', $response->json('data.0.latest_message.body'));
        $this->assertSame('open', $response->json('data.0.status'));
    }

    public function test_it_shows_operators_who_the_visitor_is_without_leaking_the_token(): void
    {
        $member = WorkspaceMember::factory()->create();
        $visitor = Visitor::factory()->create([
            'site_id' => Site::factory()->create(['workspace_id' => $member->workspace_id]),
            'name' => 'Sara',
            'email' => 'sara@example.com',
            'ip_address' => '203.0.113.7',
            'user_agent' => 'TestBrowser',
            'initial_url' => 'https://shop.example.com/pricing',
        ]);
        Conversation::factory()->create(['visitor_id' => $visitor->id]);

        $response = $this->getJson('/api/v1/panel/conversations', $this->panelHeaders($member))->assertOk();

        $this->assertSame([
            'id' => $visitor->id,
            'name' => 'Sara',
            'email' => 'sara@example.com',
            'ip_address' => '203.0.113.7',
            'user_agent' => 'TestBrowser',
            'initial_url' => 'https://shop.example.com/pricing',
        ], collect($response->json('data.0.visitor'))->only(['id', 'name', 'email', 'ip_address', 'user_agent', 'initial_url'])->all());
        $this->assertStringNotContainsString($visitor->token_hash, $response->getContent());
    }
}
