<?php

namespace App\Http\Resources;

use App\Models\Message;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A message as a VISITOR sees it. Deliberately minimal: no operator ids or names, and no ids that
 * belong to the workspace's internals.
 *
 * @mixin Message
 */
class VisitorMessageResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'conversation_id' => $this->conversation_id,
            'sender_type' => $this->sender_type->value,
            'body' => $this->body,
            'created_at' => $this->created_at,
        ];
    }
}
