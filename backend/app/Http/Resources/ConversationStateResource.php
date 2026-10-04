<?php

namespace App\Http\Resources;

use App\Models\Conversation;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The part of a conversation that changes over time, as operators see it: sent in listings and in
 * realtime events (which merge it into the list they already hold). `unread_count` comes from the
 * listing's subquery when present, otherwise from one count query.
 *
 * @mixin Conversation
 */
class ConversationStateResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'status' => $this->status->value,
            'last_seq' => $this->last_seq,
            'last_message_at' => $this->last_message_at,
            'team_read_seq' => $this->team_read_seq,
            'visitor_read_seq' => $this->visitor_read_seq,
            'unread_count' => $this->unread_count ?? $this->unreadCount(),
            'closed_at' => $this->closed_at,
        ];
    }
}
