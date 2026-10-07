<?php

namespace App\Events;

use App\Http\Resources\ConversationStateResource;
use App\Http\Resources\MessageResource;
use App\Models\Message;
use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * A new message, for the workspace's operators: broadcast on the workspace channel with the operator
 * view of the message (including who wrote it). The visitor gets MessageSentToVisitor, whose payload
 * has no operator identities. ShouldDispatchAfterCommit holds the event until the surrounding
 * transaction commits, so listeners can never see a message that was rolled back.
 */
class MessageSent implements ShouldBroadcast, ShouldDispatchAfterCommit
{
    use Dispatchable, SerializesModels;

    public function __construct(public Message $message) {}

    /** @return array<int, Channel> */
    public function broadcastOn(): array
    {
        return [new PrivateChannel("workspace.{$this->message->workspace_id}")];
    }

    public function broadcastAs(): string
    {
        return 'message.sent';
    }

    /** @return array<string, mixed> */
    public function broadcastWith(): array
    {
        // The conversation's new state rides along (status, unread count, ...), so one event is enough
        // to update both the open chat and the inbox list.
        return [
            'message' => MessageResource::make($this->message)->resolve(),
            'conversation' => ConversationStateResource::make($this->message->conversation)->resolve(),
        ];
    }
}
