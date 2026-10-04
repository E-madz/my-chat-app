<?php

namespace Tests\Feature\Broadcasting;

use App\Events\MessageSent;
use App\Events\MessageSentToVisitor;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\WorkspaceMember;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MessageSentTest extends TestCase
{
    use RefreshDatabase;

    public function test_operators_get_the_workspace_channel_with_the_operator_view(): void
    {
        $member = WorkspaceMember::factory()->create(['name' => 'Alice']);
        $message = Message::factory()->create([
            'conversation_id' => Conversation::factory()->create(['workspace_id' => $member->workspace_id])->id,
            'sender_type' => 'operator',
            'workspace_member_id' => $member->id,
            'body' => 'Hello',
        ]);
        $event = new MessageSent($message);

        $this->assertEquals([new PrivateChannel("workspace.{$message->workspace_id}")], $event->broadcastOn());
        $this->assertSame('message.sent', $event->broadcastAs());

        $payload = $event->broadcastWith()['message'];
        $this->assertSame($message->id, $payload['id']);
        $this->assertSame('Hello', $payload['body']);
        $this->assertSame(['id' => $member->id, 'name' => 'Alice', 'removed' => false], $payload['sender']);
    }

    public function test_the_visitor_gets_their_own_channel_and_a_payload_without_operator_identities(): void
    {
        $member = WorkspaceMember::factory()->create(['name' => 'Alice']);
        $message = Message::factory()->create([
            'conversation_id' => Conversation::factory()->create(['workspace_id' => $member->workspace_id])->id,
            'sender_type' => 'operator',
            'workspace_member_id' => $member->id,
            'body' => 'Hello',
        ]);
        $event = new MessageSentToVisitor($message);

        $this->assertEquals([new PrivateChannel("visitor.{$message->conversation->visitor_id}")], $event->broadcastOn());
        $this->assertSame('message.sent', $event->broadcastAs(), 'the widget listens for the same event name');

        $payload = $event->broadcastWith()['message'];
        $this->assertSame(['id', 'conversation_id', 'seq', 'sender_type', 'client_message_id', 'body', 'created_at'], array_keys($payload));
        $this->assertNull($payload['client_message_id'], "an operator's client id is not shown to the visitor");
        $this->assertStringNotContainsString('Alice', json_encode($event->broadcastWith()));
        $this->assertArrayNotHasKey('workspace_member_id', $payload);
        $this->assertArrayNotHasKey('sender', $payload);
    }

    public function test_neither_event_reaches_the_other_audience(): void
    {
        $message = Message::factory()->fromVisitor()->create();

        $operators = (new MessageSent($message))->broadcastOn();
        $visitor = (new MessageSentToVisitor($message))->broadcastOn();

        $this->assertCount(1, $operators);
        $this->assertCount(1, $visitor);
        $this->assertStringStartsWith('private-workspace.', $operators[0]->name);
        $this->assertStringStartsWith('private-visitor.', $visitor[0]->name);
    }
}
