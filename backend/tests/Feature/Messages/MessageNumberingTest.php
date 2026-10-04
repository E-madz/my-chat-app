<?php

namespace Tests\Feature\Messages;

use App\Actions\SendMessage;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Site;
use App\Models\WorkspaceMember;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\Concerns\ActsAsPanelMember;
use Tests\Concerns\InteractsWithWidget;
use Tests\TestCase;

class MessageNumberingTest extends TestCase
{
    use ActsAsPanelMember, InteractsWithWidget, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Event::fake();
    }

    private function visitorSends(array $headers, string $body)
    {
        return $this->postJson('/api/v1/widget/messages', ['body' => $body, 'client_message_id' => fake()->uuid()], $headers);
    }

    private function operatorSends(WorkspaceMember $member, Conversation $conversation, string $body)
    {
        return $this->postJson("/api/v1/panel/conversations/{$conversation->id}/messages", ['body' => $body, 'client_message_id' => fake()->uuid()], $this->panelHeaders($member));
    }

    public function test_messages_are_numbered_one_two_three_whoever_writes(): void
    {
        [$visitor, $headers] = $this->visitorWithHeaders();
        $member = WorkspaceMember::factory()->create(['workspace_id' => $visitor->workspace_id]);

        $this->visitorSends($headers, 'a')->assertCreated()->assertJsonPath('data.seq', 1);
        $conversation = Conversation::sole();
        $this->operatorSends($member, $conversation, 'b')->assertCreated()->assertJsonPath('data.seq', 2);
        $this->visitorSends($headers, 'c')->assertCreated()->assertJsonPath('data.seq', 3);
        $this->operatorSends($member, $conversation, 'd')->assertCreated()->assertJsonPath('data.seq', 4);

        $this->assertSame([1, 2, 3, 4], Message::orderBy('seq')->pluck('seq')->all());
        $this->assertSame(4, $conversation->fresh()->last_seq);
    }

    public function test_every_conversation_has_its_own_numbering(): void
    {
        $site = Site::factory()->create();
        [, $one] = $this->visitorWithHeaders($site);
        [, $two] = $this->visitorWithHeaders($site);

        $this->visitorSends($one, 'a');
        $this->visitorSends($one, 'b');
        $this->visitorSends($two, 'x')->assertJsonPath('data.seq', 1);

        $this->assertSame([2, 1], Conversation::orderBy('created_at')->orderBy('id')->pluck('last_seq')->all());
    }

    public function test_numbers_have_no_gaps_when_a_request_is_refused_or_replayed(): void
    {
        [, $headers] = $this->visitorWithHeaders();
        $retry = fake()->uuid();

        $this->postJson('/api/v1/widget/messages', ['body' => 'one', 'client_message_id' => $retry], $headers)->assertCreated();
        $this->postJson('/api/v1/widget/messages', ['body' => 'one', 'client_message_id' => $retry], $headers)->assertOk();            // replay
        $this->postJson('/api/v1/widget/messages', ['body' => '', 'client_message_id' => fake()->uuid()], $headers)->assertUnprocessable(); // invalid
        $this->postJson('/api/v1/widget/messages', ['body' => 'other', 'client_message_id' => $retry], $headers)->assertStatus(409);    // conflict
        $this->visitorSends($headers, 'two')->assertCreated()->assertJsonPath('data.seq', 2);

        $this->assertSame([1, 2], Message::orderBy('seq')->pluck('seq')->all());
    }

    public function test_a_message_carries_its_number_to_both_audiences(): void
    {
        [$visitor, $headers] = $this->visitorWithHeaders();
        $member = WorkspaceMember::factory()->create(['workspace_id' => $visitor->workspace_id]);
        $this->visitorSends($headers, 'hello');
        $conversation = Conversation::sole();

        $this->getJson("/api/v1/panel/conversations/{$conversation->id}/messages", $this->panelHeaders($member))->assertJsonPath('data.0.seq', 1);
        $this->getJson('/api/v1/widget/conversation', $headers)->assertJsonPath('data.messages.0.seq', 1);
    }

    public function test_history_is_ordered_by_number_not_by_id(): void
    {
        // ULIDs are only ordered within one process; seq is the order that counts.
        $conversation = Conversation::factory()->create();
        $member = WorkspaceMember::factory()->create(['workspace_id' => $conversation->workspace_id]);
        Message::factory()->fromVisitor()->create(['conversation_id' => $conversation->id, 'id' => '01ZZZZZZZZZZZZZZZZZZZZZZZZ', 'seq' => 1, 'body' => 'first']);
        Message::factory()->fromVisitor()->create(['conversation_id' => $conversation->id, 'id' => '01AAAAAAAAAAAAAAAAAAAAAAAA', 'seq' => 2, 'body' => 'second']);

        $response = $this->getJson("/api/v1/panel/conversations/{$conversation->id}/messages", $this->panelHeaders($member))->assertOk();

        $this->assertSame(['first', 'second'], array_column($response->json('data'), 'body'));
    }

    public function test_the_database_refuses_two_messages_with_the_same_number(): void
    {
        $conversation = Conversation::factory()->create();
        Message::factory()->create(['conversation_id' => $conversation->id, 'seq' => 1]);

        $this->expectException(UniqueConstraintViolationException::class);

        Message::factory()->create(['conversation_id' => $conversation->id, 'seq' => 1]);
    }

    public function test_the_same_number_may_exist_in_different_conversations(): void
    {
        Message::factory()->create(['conversation_id' => Conversation::factory()->create()->id, 'seq' => 1]);
        Message::factory()->create(['conversation_id' => Conversation::factory()->create()->id, 'seq' => 1]);

        $this->assertSame(2, Message::where('seq', 1)->count());
    }

    public function test_a_stale_conversation_model_cannot_make_numbers_collide(): void
    {
        // The reply path reads the counter from the locked row, not from the model it was handed.
        [$visitor, $headers] = $this->visitorWithHeaders();
        $member = WorkspaceMember::factory()->create(['workspace_id' => $visitor->workspace_id]);
        $this->visitorSends($headers, 'a');
        $stale = Conversation::sole();                       // last_seq = 1
        $this->visitorSends($headers, 'b');                  // last_seq = 2 behind its back

        $sent = app(SendMessage::class)->fromMember($member, $stale, 'c', fake()->uuid());

        $this->assertSame(3, $sent->message->seq);
        $this->assertSame(3, $stale->fresh()->last_seq);
    }
}
