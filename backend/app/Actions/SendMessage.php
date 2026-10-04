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
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Stores a message exactly once, in order.
 *
 * - Order: while the conversation row is locked, the message gets the next `seq` of its
 *   conversation (1, 2, 3 ... no gaps). That lock makes numbering safe when two people write at the
 *   same moment.
 * - Status: a message also moves the conversation along (see ConversationStatus), in the same transaction.
 * - Exactly once: the sender picks a `client_message_id` and repeats it when retrying. A repeat of a
 *   message that was stored returns the original and does nothing else (no second row, no second
 *   broadcast). Reusing the id for different content is a conflict. The unique indexes on
 *   (visitor_id, client_message_id) and (workspace_member_id, client_message_id) are the last line of
 *   defence if two identical requests race past the lookup.
 */
class SendMessage
{
    /**
     * A visitor writes. Their open conversation is reused, or created with this first message.
     */
    public function fromVisitor(Visitor $visitor, string $body, string $clientMessageId): SentMessage
    {
        $existing = fn () => Message::where('visitor_id', $visitor->id)->where('client_message_id', $clientMessageId)->first();

        return $this->once($existing, $body, null, fn () => DB::transaction(function () use ($visitor, $body, $clientMessageId, $existing) {
            // Serialize concurrent messages of one visitor (two tabs, a double click, a retry racing
            // the original): they queue here, so the lookup below sees the earlier one.
            Visitor::whereKey($visitor->id)->lockForUpdate()->first();

            if ($message = $existing()) {
                return $this->replay($message, $body, null);
            }

            // At most one non-closed conversation per visitor (a database rule too, see the
            // conversations.active_visitor_id unique index). A closed one is never reused: the
            // visitor starts a new conversation.
            $conversation = $visitor->conversations()
                ->whereIn('status', ConversationStatus::active())
                ->latest('id')
                ->first()
                ?? Conversation::create([
                    'workspace_id' => $visitor->workspace_id,
                    'site_id' => $visitor->site_id,
                    'visitor_id' => $visitor->id,
                    'status' => ConversationStatus::Open,
                ]);

            return new SentMessage($this->store($conversation, [
                'sender_type' => SenderType::Visitor,
                'visitor_id' => $visitor->id,
            ], $body, $clientMessageId), true);
        }));
    }

    /**
     * An operator replies. The caller must already have checked that the conversation
     * belongs to the member's workspace.
     */
    public function fromMember(WorkspaceMember $member, Conversation $conversation, string $body, string $clientMessageId): SentMessage
    {
        $existing = fn () => Message::where('workspace_member_id', $member->id)->where('client_message_id', $clientMessageId)->first();

        return $this->once($existing, $body, $conversation->id, fn () => DB::transaction(function () use ($member, $conversation, $body, $clientMessageId, $existing) {
            // Lock first: two operators answering at once, or one operator's retry racing the original,
            // queue on the conversation row.
            $locked = Conversation::whereKey($conversation->id)->lockForUpdate()->firstOrFail();

            if ($message = $existing()) {
                return $this->replay($message, $body, $locked->id);
            }

            if (! $locked->status->isActive()) {
                throw new ConflictHttpException('This conversation is closed. Reopen it to reply.');
            }

            return new SentMessage($this->store($locked, [
                'sender_type' => SenderType::Operator,
                'workspace_member_id' => $member->id,
            ], $body, $clientMessageId), true);
        }));
    }

    /**
     * Run the attempt; if the database reports that an identical key got in first (two requests that
     * both passed the lookup), the other one won - return its message as a retry.
     *
     * @param  Closure(): ?Message  $existing
     * @param  Closure(): SentMessage  $attempt
     */
    private function once(Closure $existing, string $body, ?string $conversationId, Closure $attempt): SentMessage
    {
        try {
            return $attempt();
        } catch (UniqueConstraintViolationException $e) {
            $message = $existing();

            if ($message === null) {
                throw $e; // a different unique index (e.g. seq): a real error, not a retry
            }

            return $this->replay($message, $body, $conversationId);
        }
    }

    /** The key was seen before: same message -> return it; anything else -> conflict. */
    private function replay(Message $message, string $body, ?string $conversationId): SentMessage
    {
        if ($message->body !== $body || ($conversationId !== null && $message->conversation_id !== $conversationId)) {
            throw new ConflictHttpException('This client_message_id was already used for a different message.');
        }

        return new SentMessage($message, false);
    }

    /** @param array<string, mixed> $sender */
    private function store(Conversation $conversation, array $sender, string $body, string $clientMessageId): Message
    {
        // Allocate the number under the conversation's row lock (a no-op that is also harmless when the
        // caller already holds it). Read the counter from the locked row, not from a stale model.
        $locked = Conversation::whereKey($conversation->id)->lockForUpdate()->firstOrFail();
        $seq = $locked->last_seq + 1;

        $message = $locked->messages()->create([
            ...$sender,
            'workspace_id' => $locked->workspace_id,
            'seq' => $seq,
            'client_message_id' => $clientMessageId,
            'body' => $body,
        ]);

        // The state machine moves with the message: an operator's reply hands the ball to the visitor
        // (open -> pending), the visitor's next message takes it back (pending -> open).
        $locked->forceFill([
            'last_seq' => $seq,
            'last_message_at' => $message->created_at,
            'status' => $locked->status->afterMessageFrom($message->sender_type),
        ])->save();

        // Two audiences, two payloads: operators see who wrote it, the visitor never does.
        MessageSent::dispatch($message);
        MessageSentToVisitor::dispatch($message);

        return $message;
    }
}
