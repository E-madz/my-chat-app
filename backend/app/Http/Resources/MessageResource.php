<?php

namespace App\Http\Resources;

use App\Enums\SenderType;
use App\Models\Message;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A message as an OPERATOR sees it, including who wrote it. Visitors get VisitorMessageResource,
 * which never carries operator identities.
 *
 * @mixin Message
 */
class MessageResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'conversation_id' => $this->conversation_id,
            'seq' => $this->seq,
            'client_message_id' => $this->client_message_id,
            'sender_type' => $this->sender_type->value,
            'visitor_id' => $this->visitor_id,
            'workspace_member_id' => $this->workspace_member_id,
            'sender' => $this->sender_type === SenderType::Operator ? $this->operatorSender() : null,
            'body' => $this->body,
            'created_at' => $this->created_at,
        ];
    }

    /**
     * Who wrote an operator message. A removed member is soft-deleted, so the name survives and
     * `removed` says they are gone; a member that no longer exists at all (hard-deleted before
     * members were soft-deleted) is reported as removed with no name.
     *
     * @return array{id: int|null, name: string|null, removed: bool}
     */
    private function operatorSender(): array
    {
        $member = $this->workspaceMember;

        return [
            'id' => $member?->id,
            'name' => $member?->name,
            'removed' => $member === null || $member->trashed(),
        ];
    }
}
