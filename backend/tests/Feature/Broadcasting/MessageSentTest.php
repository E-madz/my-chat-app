<?php

namespace Tests\Feature\Broadcasting;

use App\Events\MessageSent;
use App\Models\Message;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MessageSentTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_targets_the_workspace_and_the_visitor_channels(): void
    {
        $message = Message::factory()->fromVisitor()->create(['body' => 'Hello']);
        $event = new MessageSent($message);

        $this->assertEquals([
            new PrivateChannel("workspace.{$message->workspace_id}"),
            new PrivateChannel("visitor.{$message->conversation->visitor_id}"),
        ], $event->broadcastOn());
        $this->assertSame('message.sent', $event->broadcastAs());
        $this->assertSame('Hello', $event->broadcastWith()['message']['body']);
        $this->assertSame($message->id, $event->broadcastWith()['message']['id']);
    }
}
