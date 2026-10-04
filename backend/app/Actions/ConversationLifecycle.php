<?php

namespace App\Actions;

use App\Enums\ConversationStatus;
use App\Events\ConversationUpdated;
use App\Events\ConversationUpdatedForVisitor;
use App\Models\Conversation;
use App\Models\Visitor;
use App\Models\WorkspaceMember;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Closing, reopening and read cursors. Each change takes the conversation's row lock, re-reads the
 * row and then decides, so two operators clicking at once cannot both win. Lock order is always
 * visitor row first, conversation row second (SendMessage does the same), so these never deadlock.
 *
 * Doing nothing is a success: closing a closed conversation, reopening an open one or reading
 * nothing new returns the current state, changes nothing and broadcasts nothing.
 */
class ConversationLifecycle
{
    public function close(Conversation $conversation, WorkspaceMember $by): Conversation
    {
        return DB::transaction(function () use ($conversation, $by) {
            $locked = $this->lock($conversation);

            if ($locked->status === ConversationStatus::Closed) {
                return $locked;
            }

            $this->move($locked, ConversationStatus::Closed);
            $locked->forceFill(['closed_at' => now(), 'closed_by' => $by->id])->save();
            $this->announce($locked, toVisitor: true);

            return $locked;
        });
    }

    /** Only an operator reopens. Refused (409) if the visitor has meanwhile started another conversation. */
    public function reopen(Conversation $conversation): Conversation
    {
        try {
            return DB::transaction(function () use ($conversation) {
                Visitor::whereKey($conversation->visitor_id)->lockForUpdate()->first();
                $locked = $this->lock($conversation);

                if ($locked->status !== ConversationStatus::Closed) {
                    return $locked;
                }

                $taken = Conversation::where('visitor_id', $locked->visitor_id)
                    ->whereIn('status', ConversationStatus::active())
                    ->exists();

                if ($taken) {
                    throw new ConflictHttpException('This visitor already has an active conversation.');
                }

                $this->move($locked, ConversationStatus::Open);
                $locked->forceFill(['closed_at' => null, 'closed_by' => null])->save();
                $this->announce($locked, toVisitor: true);

                return $locked;
            });
        } catch (UniqueConstraintViolationException) {
            // The database's own rule (one non-closed conversation per visitor) caught a race.
            throw new ConflictHttpException('This visitor already has an active conversation.');
        }
    }

    /** The team has read the visitor's messages up to `$seq`. The cursor only moves forward. */
    public function readByTeam(Conversation $conversation, int $seq): Conversation
    {
        return DB::transaction(function () use ($conversation, $seq) {
            $locked = $this->lock($conversation);
            $to = min($seq, $locked->last_seq);

            if ($to > $locked->team_read_seq) {
                $locked->forceFill(['team_read_seq' => $to])->save();
                // Other operators clear their unread badge; the visitor sees "Seen".
                $this->announce($locked, toVisitor: true);
            }

            return $locked;
        });
    }

    /** The visitor has read the operators' messages up to `$seq` in their active conversation. */
    public function readByVisitor(Visitor $visitor, int $seq): ?Conversation
    {
        $active = $visitor->activeConversation();

        if ($active === null) {
            return null;
        }

        return DB::transaction(function () use ($active, $seq) {
            $locked = $this->lock($active);
            $to = min($seq, $locked->last_seq);

            if ($to > $locked->visitor_read_seq) {
                $locked->forceFill(['visitor_read_seq' => $to])->save();
                $this->announce($locked, toVisitor: false);
            }

            return $locked;
        });
    }

    private function lock(Conversation $conversation): Conversation
    {
        return Conversation::whereKey($conversation->id)->lockForUpdate()->firstOrFail();
    }

    private function move(Conversation $conversation, ConversationStatus $next): void
    {
        if (! $conversation->status->canMoveTo($next)) {
            throw new ConflictHttpException("A {$conversation->status->value} conversation cannot become {$next->value}.");
        }

        $conversation->status = $next;
    }

    private function announce(Conversation $conversation, bool $toVisitor): void
    {
        ConversationUpdated::dispatch($conversation);

        if ($toVisitor) {
            ConversationUpdatedForVisitor::dispatch($conversation);
        }
    }
}
