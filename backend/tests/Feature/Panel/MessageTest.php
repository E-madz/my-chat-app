<?php

namespace Tests\Feature\Panel;

use App\Enums\SenderType;
use App\Events\MessageSent;
use App\Events\MessageSentToVisitor;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\WorkspaceMember;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\Concerns\ActsAsPanelMember;
use Tests\TestCase;

class MessageTest extends TestCase
{
    use ActsAsPanelMember, RefreshDatabase;

    public function test_it_requires_authentication(): void
    {
        $conversation = Conversation::factory()->create();

        $this->getJson("/api/v1/panel/conversations/{$conversation->id}/messages")->assertUnauthorized();
        $this->postJson("/api/v1/panel/conversations/{$conversation->id}/messages", ['body' => 'Hi', 'client_message_id' => fake()->uuid()])->assertUnauthorized();
    }

    public function test_it_lists_a_conversations_messages_oldest_first(): void
    {
        $member = WorkspaceMember::factory()->create();
        $conversation = Conversation::factory()->create(['workspace_id' => $member->workspace_id]);
        Message::factory()->fromVisitor()->create(['conversation_id' => $conversation->id, 'body' => 'First']);
        Message::factory()->fromVisitor()->create(['conversation_id' => $conversation->id, 'body' => 'Second']);
        Message::factory()->create(); // another conversation

        $response = $this->getJson("/api/v1/panel/conversations/{$conversation->id}/messages", $this->panelHeaders($member))->assertOk();

        $this->assertSame(['First', 'Second'], array_column($response->json('data'), 'body'));
    }

    public function test_an_operator_reply_is_stored_and_broadcast(): void
    {
        Event::fake([MessageSent::class, MessageSentToVisitor::class]);
        $member = WorkspaceMember::factory()->create();
        $conversation = Conversation::factory()->create(['workspace_id' => $member->workspace_id, 'last_message_at' => now()->subDay()]);

        $this->postJson("/api/v1/panel/conversations/{$conversation->id}/messages", ['body' => 'How can I help?', 'client_message_id' => fake()->uuid()], $this->panelHeaders($member))
            ->assertCreated()
            ->assertJsonPath('data.sender_type', 'operator')
            ->assertJsonPath('data.workspace_member_id', $member->id);

        $message = Message::sole();
        $this->assertSame(SenderType::Operator, $message->sender_type);
        $this->assertSame($member->id, $message->workspace_member_id);
        $this->assertNull($message->visitor_id);
        $this->assertSame($conversation->workspace_id, $message->workspace_id);
        $this->assertTrue($conversation->fresh()->last_message_at->isToday());

        Event::assertDispatched(MessageSent::class, fn (MessageSent $e) => $e->message->is($message));
        Event::assertDispatched(MessageSentToVisitor::class, fn (MessageSentToVisitor $e) => $e->message->is($message));
    }

    public function test_another_workspaces_conversation_is_not_found(): void
    {
        Event::fake([MessageSent::class, MessageSentToVisitor::class]);
        $member = WorkspaceMember::factory()->create();
        $foreign = Conversation::factory()->create();
        $headers = $this->panelHeaders($member);

        $this->getJson("/api/v1/panel/conversations/{$foreign->id}/messages", $headers)->assertNotFound();
        $this->postJson("/api/v1/panel/conversations/{$foreign->id}/messages", ['body' => 'Hi', 'client_message_id' => fake()->uuid()], $headers)->assertNotFound();

        $this->assertDatabaseCount('messages', 0);
        Event::assertNotDispatched(MessageSent::class);
    }

    public function test_it_validates_the_body(): void
    {
        $member = WorkspaceMember::factory()->create();
        $conversation = Conversation::factory()->create(['workspace_id' => $member->workspace_id]);

        $this->postJson("/api/v1/panel/conversations/{$conversation->id}/messages", ['body' => '', 'client_message_id' => fake()->uuid()], $this->panelHeaders($member))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('body');
    }
}
