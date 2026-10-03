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
            'visitor' => [
                'id' => $this->visitor_id,
                'name' => $this->whenLoaded('visitor', fn () => $this->visitor->name),
            ],
            'last_message_at' => $this->last_message_at,
            'latest_message' => MessageResource::make($this->whenLoaded('latestMessage')),
        ];
    }
}
