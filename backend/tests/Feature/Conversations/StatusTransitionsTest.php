<?php

namespace Tests\Feature\Conversations;

use App\Enums\ConversationStatus;
use App\Enums\SenderType;
use App\Models\Conversation;
use App\Models\WorkspaceMember;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\ActsAsPanelMember;
use Tests\Concerns\InteractsWithWidget;
use Tests\TestCase;

class StatusTransitionsTest extends TestCase
{
    use ActsAsPanelMember, InteractsWithWidget, RefreshDatabase;

    public function test_the_transition_table(): void
    {
        $allowed = [
            'open' => ['pending', 'closed'],
            'pending' => ['open', 'closed'],
            'closed' => ['open'],
        ];

        foreach (ConversationStatus::cases() as $from) {
            foreach (ConversationStatus::cases() as $to) {
                $this->assertSame(
                    in_array($to->value, $allowed[$from->value], true),
                    $from->canMoveTo($to),
                    "{$from->value} -> {$to->value}",
                );
            }
        }
    }

    public function test_messages_move_the_status_only_in_the_agreed_directions(): void
    {
        $expected = [
            // [current status, sender] => status afterwards
            ['open', SenderType::Operator, 'pending'],
            ['open', SenderType::Visitor, 'open'],
            ['pending', SenderType::Visitor, 'open'],
            ['pending', SenderType::Operator, 'pending'],
            ['closed', SenderType::Visitor, 'closed'],
            ['closed', SenderType::Operator, 'closed'],
        ];

        foreach ($expected as [$from, $sender, $to]) {
            $this->assertSame($to, ConversationStatus::from($from)->afterMessageFrom($sender)->value, "{$from} + {$sender->value}");
        }
    }

    public function test_an_operator_reply_makes_it_pending_and_the_visitors_next_message_reopens_it(): void
    {
        [$visitor, $widget] = $this->visitorWithHeaders();
        $member = WorkspaceMember::factory()->create(['workspace_id' => $visitor->workspace_id]);

        $this->postJson('/api/v1/widget/messages', ['body' => 'Hi', 'client_message_id' => fake()->uuid()], $widget)->assertCreated();
        $conversation = Conversation::sole();
        $this->assertSame(ConversationStatus::Open, $conversation->status);

        $this->postJson("/api/v1/panel/conversations/{$conversation->id}/messages", ['body' => 'Hello', 'client_message_id' => fake()->uuid()], $this->panelHeaders($member))->assertCreated();
        $this->assertSame(ConversationStatus::Pending, $conversation->fresh()->status);

        $this->postJson("/api/v1/panel/conversations/{$conversation->id}/messages", ['body' => 'Anything else?', 'client_message_id' => fake()->uuid()], $this->panelHeaders($member))->assertCreated();
        $this->assertSame(ConversationStatus::Pending, $conversation->fresh()->status, 'a second reply keeps it pending');

        $this->postJson('/api/v1/widget/messages', ['body' => 'Yes!', 'client_message_id' => fake()->uuid()], $widget)->assertCreated();
        $this->assertSame(ConversationStatus::Open, $conversation->fresh()->status);
        $this->assertSame(1, Conversation::count(), 'still the same conversation');
    }

    public function test_a_retried_reply_does_not_move_the_status_again(): void
    {
        [$visitor, $widget] = $this->visitorWithHeaders();
        $member = WorkspaceMember::factory()->create(['workspace_id' => $visitor->workspace_id]);
        $this->postJson('/api/v1/widget/messages', ['body' => 'Hi', 'client_message_id' => fake()->uuid()], $widget);
        $conversation = Conversation::sole();
        $key = fake()->uuid();

        $this->postJson("/api/v1/panel/conversations/{$conversation->id}/messages", ['body' => 'Hello', 'client_message_id' => $key], $this->panelHeaders($member))->assertCreated();
        // The visitor answers, then the operator's client retries its old request.
        $this->postJson('/api/v1/widget/messages', ['body' => 'Yes', 'client_message_id' => fake()->uuid()], $widget);
        $this->assertSame(ConversationStatus::Open, $conversation->fresh()->status);

        $this->postJson("/api/v1/panel/conversations/{$conversation->id}/messages", ['body' => 'Hello', 'client_message_id' => $key], $this->panelHeaders($member))->assertOk();
        $this->assertSame(ConversationStatus::Open, $conversation->fresh()->status, 'a replay is a pure read');
    }

    public function test_the_widget_reads_history_while_the_conversation_is_pending(): void
    {
        [$visitor, $widget] = $this->visitorWithHeaders();
        $member = WorkspaceMember::factory()->create(['workspace_id' => $visitor->workspace_id]);
        $this->postJson('/api/v1/widget/messages', ['body' => 'Hi', 'client_message_id' => fake()->uuid()], $widget);
        $conversation = Conversation::sole();
        $this->postJson("/api/v1/panel/conversations/{$conversation->id}/messages", ['body' => 'Hello', 'client_message_id' => fake()->uuid()], $this->panelHeaders($member));
        $this->assertSame(ConversationStatus::Pending, $conversation->fresh()->status);

        $this->getJson('/api/v1/widget/messages?before_seq=3', $widget)->assertOk()->assertJsonCount(2, 'data');
        $this->getJson('/api/v1/widget/messages?after_seq=1', $widget)->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/widget/conversation', $widget)->assertOk()->assertJsonPath('data.status', 'pending')->assertJsonCount(2, 'data.messages');
    }
}
