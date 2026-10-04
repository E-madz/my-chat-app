<?php

namespace App\Actions;

use App\Models\Message;

/** What SendMessage did: stored a new message, or recognised a retry and returned the original. */
final readonly class SentMessage
{
    public function __construct(public Message $message, public bool $created) {}
}
