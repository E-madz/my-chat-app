<?php

namespace App\Enums;

/**
 * The life of a conversation:
 *
 *   open    --operator replies-->  pending   (the ball is in the visitor's court)
 *   pending --visitor writes--->   open
 *   open|pending --operator closes--> closed
 *   closed  --operator reopens-->  open      (only an operator reopens; a visitor who writes after a
 *                                            close starts a NEW conversation instead)
 *
 * Everything that changes status goes through this table, so an impossible move fails loudly.
 */
enum ConversationStatus: string
{
    case Open = 'open';
    case Pending = 'pending';
    case Closed = 'closed';

    /** Not closed: the states in which a visitor has "their" conversation. */
    public function isActive(): bool
    {
        return $this !== self::Closed;
    }

    /** @return array<int, self> */
    public static function active(): array
    {
        return [self::Open, self::Pending];
    }

    public function canMoveTo(self $next): bool
    {
        return match ($this) {
            self::Open => in_array($next, [self::Pending, self::Closed], true),
            self::Pending => in_array($next, [self::Open, self::Closed], true),
            self::Closed => $next === self::Open,
        };
    }

    /** The status after a message from this kind of sender (same status when nothing changes). */
    public function afterMessageFrom(SenderType $sender): self
    {
        $next = match (true) {
            $sender === SenderType::Operator && $this === self::Open => self::Pending,
            $sender === SenderType::Visitor && $this === self::Pending => self::Open,
            default => $this,
        };

        return $next;
    }
}
