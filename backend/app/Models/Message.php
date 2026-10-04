<?php

namespace App\Models;

use App\Enums\SenderType;
use App\Tenancy\BelongsToWorkspace;
use Database\Factories\MessageFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['workspace_id', 'conversation_id', 'seq', 'client_message_id', 'sender_type', 'visitor_id', 'workspace_member_id', 'body'])]
class Message extends Model
{
    /** @use HasFactory<MessageFactory> */
    use BelongsToWorkspace, HasFactory, HasUlids;

    // Messages are immutable for now: the table has no updated_at column.
    public const UPDATED_AT = null;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'sender_type' => SenderType::class,
            'seq' => 'integer',
        ];
    }

    /** @return BelongsTo<Conversation, $this> */
    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
    }

    /** @return BelongsTo<Visitor, $this> */
    public function visitor(): BelongsTo
    {
        return $this->belongsTo(Visitor::class);
    }

    /** @return BelongsTo<WorkspaceMember, $this> */
    public function workspaceMember(): BelongsTo
    {
        // Removed members are soft-deleted; the message must still say who wrote it.
        return $this->belongsTo(WorkspaceMember::class)->withTrashed();
    }
}
