<?php

namespace App\Events;

use App\Http\Resources\VisitorConversationStateResource;
use App\Models\Conversation;
use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * A conversation's status or read cursor changed (visitor view). Separate from the visitor/operator
 * counterpart for the same reason as MessageSent: each audience gets its own payload.
 */
class ConversationUpdatedForVisitor implements ShouldBroadcast, ShouldDispatchAfterCommit
{
    use Dispatchable, SerializesModels;

    public function __construct(public Conversation $conversation) {}

    /** @return array<int, Channel> */
    public function broadcastOn(): array
    {
        return [new PrivateChannel("visitor.{$this->conversation->visitor_id}")];
    }

    public function broadcastAs(): string
    {
        return 'conversation.updated';
    }

    /** @return array<string, mixed> */
    public function broadcastWith(): array
    {
        return ['conversation' => VisitorConversationStateResource::make($this->conversation)->resolve()];
    }
}
