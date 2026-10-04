<?php

namespace App\Actions;

use App\Enums\ConversationStatus;
use App\Enums\SenderType;
use App\Events\MessageSent;
use App\Events\MessageSentToVisitor;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Visitor;
use App\Models\WorkspaceMember;
use Illuminate\Support\Facades\DB;

class SendMessage
{
    /**
     * A visitor writes. Their open conversation is reused, or created with this first message.
     */
    public function fromVisitor(Visitor $visitor, string $body): Message
    {
        return DB::transaction(function () use ($visitor, $body) {
            // Serialize concurrent first messages of one visitor (two tabs, a double click),
            // otherwise both could miss the open conversation and each create one.
            Visitor::whereKey($visitor->id)->lockForUpdate()->first();

            $conversation = $visitor->conversations()
                ->where('status', ConversationStatus::Open)
                ->latest('id')
                ->first()
                ?? Conversation::create([
                    'workspace_id' => $visitor->workspace_id,
                    'site_id' => $visitor->site_id,
                    'visitor_id' => $visitor->id,
                    'status' => ConversationStatus::Open,
                ]);

            return $this->store($conversation, [
                'sender_type' => SenderType::Visitor,
                'visitor_id' => $visitor->id,
            ], $body);
        });
    }

    /**
     * An operator replies. The caller must already have checked that the conversation
     * belongs to the member's workspace.
     */
    public function fromMember(WorkspaceMember $member, Conversation $conversation, string $body): Message
    {
        return DB::transaction(fn () => $this->store($conversation, [
            'sender_type' => SenderType::Operator,
            'workspace_member_id' => $member->id,
        ], $body));
    }

    /** @param array<string, mixed> $sender */
    private function store(Conversation $conversation, array $sender, string $body): Message
    {
        $message = $conversation->messages()->create([
            ...$sender,
            'workspace_id' => $conversation->workspace_id,
            'body' => $body,
        ]);

        $conversation->update(['last_message_at' => $message->created_at]);

        // Two audiences, two payloads: operators see who wrote it, the visitor never does.
        MessageSent::dispatch($message);
        MessageSentToVisitor::dispatch($message);

        return $message;
    }
}
