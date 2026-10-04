<?php

namespace App\Http\Resources;

use App\Models\Conversation;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Conversation */
class ConversationResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'status' => $this->status->value,
            'site_id' => $this->site_id,
            // Which website the visitor is chatting on. Just the name: operators never see site keys.
            'site' => $this->whenLoaded('site', fn () => ['id' => $this->site->id, 'name' => $this->site->name]),
            'visitor_id' => $this->visitor_id,
            'visitor' => VisitorResource::make($this->whenLoaded('visitor')),
            'last_message_at' => $this->last_message_at,
            'latest_message' => MessageResource::make($this->whenLoaded('latestMessage')),
        ];
    }
}
