<?php

namespace App\Events;

use App\Http\Resources\VisitorConversationStateResource;
use App\Http\Resources\VisitorMessageResource;
use App\Models\Message;
use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * The same new message, for the visitor's widget. It is a separate event (with the same broadcast
 * name, so the widget listens to `message.sent` either way) because the two audiences must receive
 * different payloads: one event cannot vary its payload per channel.
 */
class MessageSentToVisitor implements ShouldBroadcast, ShouldDispatchAfterCommit
{
    use Dispatchable, SerializesModels;

    public function __construct(public Message $message) {}

    /** @return array<int, Channel> */
    public function broadcastOn(): array
    {
        return [new PrivateChannel("visitor.{$this->message->conversation->visitor_id}")];
    }

    public function broadcastAs(): string
    {
        return 'message.sent';
    }

    /** @return array<string, mixed> */
    public function broadcastWith(): array
    {
        return [
            'message' => VisitorMessageResource::make($this->message)->resolve(),
            'conversation' => VisitorConversationStateResource::make($this->message->conversation)->resolve(),
        ];
    }
}
