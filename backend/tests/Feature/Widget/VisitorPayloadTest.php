<?php

namespace Tests\Feature\Widget;

use App\Enums\WorkspaceRole;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Visitor;
use App\Models\WorkspaceMember;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithWidget;
use Tests\TestCase;

/** A visitor learns nothing about the operators' internals from the API. */
class VisitorPayloadTest extends TestCase
{
    use InteractsWithWidget, RefreshDatabase;

    private const KEYS = ['id', 'conversation_id', 'seq', 'sender_type', 'client_message_id', 'body', 'created_at'];

    public function test_operator_replies_reach_the_widget_without_any_operator_identity(): void
    {
        [$visitor, $headers] = $this->visitorWithHeaders();
        $alice = WorkspaceMember::factory()->create(['workspace_id' => $visitor->workspace_id, 'name' => 'Alice Secret', 'role' => WorkspaceRole::Admin]);
        $conversation = Conversation::factory()->create(['visitor_id' => $visitor->id]);
        Message::factory()->fromVisitor()->create(['conversation_id' => $conversation->id, 'body' => 'Question']);
        Message::factory()->create([
            'conversation_id' => $conversation->id,
            'sender_type' => 'operator',
            'workspace_member_id' => $alice->id,
            'body' => 'Answer',
        ]);

        $response = $this->getJson('/api/v1/widget/conversation', $headers)->assertOk();

        foreach ($response->json('data.messages') as $message) {
            $this->assertSame(self::KEYS, array_keys($message));
        }
        $this->assertSame(['Question', 'Answer'], array_column($response->json('data.messages'), 'body'));
        $this->assertSame('operator', $response->json('data.messages.1.sender_type'));
        $this->assertStringNotContainsString('Alice Secret', $response->getContent());
        $this->assertStringNotContainsString('workspace_member_id', $response->getContent());
    }

    public function test_the_message_a_visitor_sends_comes_back_in_the_same_minimal_shape(): void
    {
        [, $headers] = $this->visitorWithHeaders();

        $response = $this->postJson('/api/v1/widget/messages', ['body' => 'Hi', 'client_message_id' => fake()->uuid()], $headers)->assertCreated();

        $this->assertSame(self::KEYS, array_keys($response->json('data')));
    }

    public function test_a_visitor_never_sees_other_visitors_or_workspace_ids_in_messages(): void
    {
        [$visitor, $headers] = $this->visitorWithHeaders();
        $response = $this->postJson('/api/v1/widget/messages', ['body' => 'Hi', 'client_message_id' => fake()->uuid()], $headers)->assertCreated();

        $this->assertArrayNotHasKey('visitor_id', $response->json('data'));
        $this->assertArrayNotHasKey('workspace_id', $response->json('data'));
        $this->assertNotNull($visitor);
        $this->assertInstanceOf(Visitor::class, $visitor);
    }
}
