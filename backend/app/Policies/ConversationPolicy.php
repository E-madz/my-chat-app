<?php

namespace App\Policies;

use App\Models\Conversation;
use App\Models\WorkspaceMember;

/**
 * Every role - owner, admin and operator - may read and answer every conversation of its own
 * workspace. Conversation assignment (slice 5) is where this will become finer-grained.
 * A conversation of another workspace is never accessible, whatever the role.
 */
class ConversationPolicy
{
    public function view(WorkspaceMember $member, Conversation $conversation): bool
    {
        return $member->workspace_id === $conversation->workspace_id;
    }

    public function reply(WorkspaceMember $member, Conversation $conversation): bool
    {
        return $this->view($member, $conversation);
    }

    /** Close, reopen and mark-as-read: anyone who may read the conversation. */
    public function manage(WorkspaceMember $member, Conversation $conversation): bool
    {
        return $this->view($member, $conversation);
    }
}
