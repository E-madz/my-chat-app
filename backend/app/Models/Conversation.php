<?php

namespace App\Models;

use App\Enums\ConversationStatus;
use App\Enums\SenderType;
use App\Tenancy\BelongsToWorkspace;
use Database\Factories\ConversationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable(['workspace_id', 'site_id', 'visitor_id', 'status', 'last_seq', 'last_message_at', 'team_read_seq', 'visitor_read_seq', 'closed_at', 'closed_by'])]
class Conversation extends Model
{
    /** @use HasFactory<ConversationFactory> */
    use BelongsToWorkspace, HasFactory, HasUlids;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'status' => ConversationStatus::class,
            'last_seq' => 'integer',
            'team_read_seq' => 'integer',
            'visitor_read_seq' => 'integer',
            'closed_at' => 'datetime',
            'last_message_at' => 'datetime',
        ];
    }

    /** Visitor messages the team has not read yet (everything after the team's read cursor). */
    public function unreadCount(): int
    {
        return $this->messages()->where('sender_type', SenderType::Visitor)->where('seq', '>', $this->team_read_seq)->count();
    }

    /**
     * Add `unread_count` to a listing in one query (a correlated subquery), instead of one per row.
     *
     * @param  Builder<Conversation>  $query
     */
    public function scopeWithUnreadCount(Builder $query): void
    {
        $query->withCount(['messages as unread_count' => fn ($messages) => $messages
            ->where('sender_type', SenderType::Visitor)
            ->whereColumn('messages.seq', '>', 'conversations.team_read_seq')]);
    }

    /** @return BelongsTo<Workspace, $this> */
    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    /** @return BelongsTo<Site, $this> */
    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
    }

    /** @return BelongsTo<Visitor, $this> */
    public function visitor(): BelongsTo
    {
        return $this->belongsTo(Visitor::class);
    }

    /** @return HasMany<Message, $this> */
    public function messages(): HasMany
    {
        return $this->hasMany(Message::class);
    }

    /** @return HasOne<Message, $this> */
    public function latestMessage(): HasOne
    {
        return $this->hasOne(Message::class)->latestOfMany();
    }
}
