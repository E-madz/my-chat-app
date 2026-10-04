<?php

namespace App\Queries;

use App\Models\Conversation;
use App\Models\Message;
use Illuminate\Support\Collection;

/**
 * A window onto a conversation's history, addressed by message number (`seq`):
 *
 *   latest        no cursor      the newest `limit` messages
 *   earlier       before_seq=N   the `limit` messages just before N
 *   later         after_seq=N    the `limit` messages just after N (to catch up)
 *
 * Messages always come back oldest first. `seq` is unique and gap-free per conversation, so a cursor
 * is just a number the client already holds, and each query is a range scan on (conversation_id, seq).
 * One extra row is read to know whether there is more, without a COUNT.
 */
final class MessageWindow
{
    public const DEFAULT_LIMIT = 50;

    public const MAX_LIMIT = 100;

    /**
     * @param  array<int, string>  $with  relations to load on the messages
     * @return array{messages: Collection<int, Message>, meta: array<string, mixed>}
     */
    public static function fetch(Conversation $conversation, ?int $beforeSeq, ?int $afterSeq, int $limit = self::DEFAULT_LIMIT, array $with = []): array
    {
        $query = Message::where('conversation_id', $conversation->id)->with($with);

        if ($afterSeq !== null) {
            $rows = $query->where('seq', '>', $afterSeq)->orderBy('seq')->limit($limit + 1)->get();

            return [
                'messages' => $rows->take($limit)->values(),
                'meta' => ['has_more_after' => $rows->count() > $limit, 'last_seq' => $conversation->last_seq],
            ];
        }

        if ($beforeSeq !== null) {
            $query->where('seq', '<', $beforeSeq);
        }

        $rows = $query->orderByDesc('seq')->limit($limit + 1)->get();

        return [
            'messages' => $rows->take($limit)->reverse()->values(),
            'meta' => ['has_more_before' => $rows->count() > $limit, 'last_seq' => $conversation->last_seq],
        ];
    }
}
