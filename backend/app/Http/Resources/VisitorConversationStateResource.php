<?php

namespace App\Http\Resources;

use App\Models\Conversation;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * What a VISITOR may know about their conversation: whether it is still going, and how far the team
 * has read (for "Seen"). No operator identities, no counts of internal state.
 *
 * @mixin Conversation
 */
class VisitorConversationStateResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'status' => $this->status->value,
            'team_read_seq' => $this->team_read_seq,
        ];
    }
}
