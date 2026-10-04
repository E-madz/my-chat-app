<?php

namespace Tests\Feature\Widget;

use App\Enums\ConversationStatus;
use App\Enums\SenderType;
use App\Events\MessageSent;
use App\Events\MessageSentToVisitor;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Site;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\Concerns\InteractsWithWidget;
use Tests\TestCase;

class MessageTest extends TestCase
{
    use InteractsWithWidget, RefreshDatabase;

    public function test_the_first_message_starts_a_conversation_and_is_broadcast(): void
    {
        Event::fake([MessageSent::class, MessageSentToVisitor::class]);
        [$visitor, $headers] = $this->visitorWithHeaders();

        $response = $this->postJson('/api/v1/widget/messages', ['body' => 'Hello', 'client_message_id' => fake()->uuid()], $headers);

        $response->assertCreated()->assertJsonPath('data.body', 'Hello')->assertJsonPath('data.sender_type', 'visitor');

        $conversation = Conversation::sole();
        $this->assertSame($visitor->id, $conversation->visitor_id);
        $this->assertSame($visitor->workspace_id, $conversation->workspace_id);
        $this->assertSame($visitor->site_id, $conversation->site_id);
        $this->assertSame(ConversationStatus::Open, $conversation->status);
        $this->assertNotNull($conversation->last_message_at);

        $message = Message::sole();
        $this->assertSame($conversation->id, $message->conversation_id);
        $this->assertSame($visitor->workspace_id, $message->workspace_id);
        $this->assertSame(SenderType::Visitor, $message->sender_type);
        $this->assertSame($visitor->id, $message->visitor_id);
        $this->assertNull($message->workspace_member_id);

        Event::assertDispatched(MessageSent::class, fn (MessageSent $e) => $e->message->is($message));
        Event::assertDispatched(MessageSentToVisitor::class, fn (MessageSentToVisitor $e) => $e->message->is($message));
    }

    public function test_later_messages_reuse_the_open_conversation(): void
    {
        Event::fake([MessageSent::class, MessageSentToVisitor::class]);
        [, $headers] = $this->visitorWithHeaders();

        $this->postJson('/api/v1/widget/messages', ['body' => 'One', 'client_message_id' => fake()->uuid()], $headers)->assertCreated();
        $this->postJson('/api/v1/widget/messages', ['body' => 'Two', 'client_message_id' => fake()->uuid()], $headers)->assertCreated();

        $this->assertSame(1, Conversation::count());
        $this->assertSame(2, Message::count());
    }

    public function test_a_closed_conversation_is_not_reused(): void
    {
        Event::fake([MessageSent::class, MessageSentToVisitor::class]);
        [$visitor, $headers] = $this->visitorWithHeaders();
        Conversation::factory()->create(['visitor_id' => $visitor->id, 'status' => ConversationStatus::Closed]);

        $this->postJson('/api/v1/widget/messages', ['body' => 'Back again', 'client_message_id' => fake()->uuid()], $headers)->assertCreated();

        $this->assertSame(2, Conversation::count());
        $this->assertSame(1, Conversation::where('status', ConversationStatus::Open)->count());
    }

    public function test_it_requires_a_valid_visitor_token(): void
    {
        $this->postJson('/api/v1/widget/messages', ['body' => 'Hi', 'client_message_id' => fake()->uuid()], $this->widgetHeaders())->assertUnauthorized();
        $this->postJson('/api/v1/widget/messages', ['body' => 'Hi', 'client_message_id' => fake()->uuid()], $this->widgetHeaders('wrong'))->assertUnauthorized();

        $this->assertDatabaseCount('messages', 0);
    }

    public function test_the_stored_hash_is_not_usable_as_a_token(): void
    {
        [$visitor] = $this->visitorWithHeaders();

        $this->postJson('/api/v1/widget/messages', ['body' => 'Hi', 'client_message_id' => fake()->uuid()], $this->widgetHeaders($visitor->token_hash))
            ->assertUnauthorized();
    }

    public function test_it_validates_the_body(): void
    {
        [, $headers] = $this->visitorWithHeaders();

        $this->postJson('/api/v1/widget/messages', ['body' => '', 'client_message_id' => fake()->uuid()], $headers)->assertUnprocessable()->assertJsonValidationErrors('body');
        $this->postJson('/api/v1/widget/messages', [], $headers)->assertUnprocessable()->assertJsonValidationErrors('body');
        $this->postJson('/api/v1/widget/messages', ['body' => str_repeat('a', 4001), 'client_message_id' => fake()->uuid()], $headers)->assertUnprocessable()->assertJsonValidationErrors('body');

        $this->assertDatabaseCount('messages', 0);
    }

    public function test_it_resumes_the_conversation_after_a_reload(): void
    {
        Event::fake([MessageSent::class, MessageSentToVisitor::class]);
        [, $headers] = $this->visitorWithHeaders();

        $this->getJson('/api/v1/widget/conversation', $headers)
            ->assertOk()
            ->assertJsonPath('data.conversation_id', null)
            ->assertJsonPath('data.messages', []);

        $this->postJson('/api/v1/widget/messages', ['body' => 'One', 'client_message_id' => fake()->uuid()], $headers);
        $this->postJson('/api/v1/widget/messages', ['body' => 'Two', 'client_message_id' => fake()->uuid()], $headers);

        $response = $this->getJson('/api/v1/widget/conversation', $headers)->assertOk();

        $this->assertSame(Conversation::sole()->id, $response->json('data.conversation_id'));
        $this->assertSame(['One', 'Two'], array_column($response->json('data.messages'), 'body'));
    }

    public function test_a_visitor_only_sees_their_own_conversation(): void
    {
        Event::fake([MessageSent::class, MessageSentToVisitor::class]);
        $site = Site::factory()->create();
        [, $alice] = $this->visitorWithHeaders($site);
        [, $bob] = $this->visitorWithHeaders($site);

        $this->postJson('/api/v1/widget/messages', ['body' => 'Alice secret', 'client_message_id' => fake()->uuid()], $alice);

        $this->getJson('/api/v1/widget/conversation', $bob)
            ->assertOk()
            ->assertJsonPath('data.conversation_id', null)
            ->assertJsonPath('data.messages', []);
    }

    public function test_the_conversation_endpoint_requires_a_valid_token(): void
    {
        $this->getJson('/api/v1/widget/conversation', $this->widgetHeaders())->assertUnauthorized();
    }
}
