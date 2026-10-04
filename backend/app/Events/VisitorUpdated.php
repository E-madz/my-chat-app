<?php

namespace App\Events;

use App\Http\Resources\VisitorResource;
use App\Models\Visitor;
use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * A visitor changed their profile. Operators see it live.
 *
 * Broadcast on the workspace channel ONLY. The payload is the operator's view of the visitor
 * (IP address, user agent, ...), which must never reach the visitor's own channel.
 */
class VisitorUpdated implements ShouldBroadcast, ShouldDispatchAfterCommit
{
    use Dispatchable, SerializesModels;

    public function __construct(public Visitor $visitor) {}

    /** @return array<int, Channel> */
    public function broadcastOn(): array
    {
        return [new PrivateChannel("workspace.{$this->visitor->workspace_id}")];
    }

    public function broadcastAs(): string
    {
        return 'visitor.updated';
    }

    /** @return array<string, mixed> */
    public function broadcastWith(): array
    {
        return ['visitor' => VisitorResource::make($this->visitor)->resolve()];
    }
}
