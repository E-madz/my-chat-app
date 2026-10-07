<?php

namespace App\Policies;

use App\Enums\WorkspaceRole;
use App\Models\WorkspaceMember;

/**
 * Who may manage whom. The rule is one sentence: you may act on someone only if you outrank them
 * (owner > admin > operator), you never act on yourself except to rename yourself, and nobody can
 * touch the owner. Every ability also requires the target to be in the actor's workspace.
 *
 * | ability       | owner                | admin            | operator |
 * |---------------|----------------------|------------------|----------|
 * | viewAny       | yes                  | yes              | yes      |
 * | create        | admin, operator      | operator         | no       |
 * | update (name) | anyone below, self   | operators, self  | self     |
 * | changeRole    | admin <-> operator   | no               | no       |
 * | setPassword   | anyone below         | operators        | no       |
 * | delete        | anyone below         | operators        | no       |
 */
class WorkspaceMemberPolicy
{
    public function viewAny(WorkspaceMember $actor): bool
    {
        return true;
    }

    /** May this actor create members at all (the role is checked by createWithRole). */
    public function create(WorkspaceMember $actor): bool
    {
        return $actor->role->outranks(WorkspaceRole::Operator);
    }

    public function createWithRole(WorkspaceMember $actor, WorkspaceRole $role): bool
    {
        return in_array($role, WorkspaceRole::assignable(), true) && $actor->role->outranks($role);
    }

    /** Rename. Everyone may rename themselves. */
    public function update(WorkspaceMember $actor, WorkspaceMember $target): bool
    {
        return $this->sameWorkspace($actor, $target)
            && ($actor->is($target) || $actor->role->outranks($target->role));
    }

    /** Only the owner changes roles, and only between admin and operator. */
    public function changeRole(WorkspaceMember $actor, WorkspaceMember $target): bool
    {
        return $this->sameWorkspace($actor, $target)
            && $actor->role === WorkspaceRole::Owner
            && ! $actor->is($target)
            && $target->role !== WorkspaceRole::Owner;
    }

    /** Set somebody else's password (members change their own through PUT /auth/password). */
    public function setPassword(WorkspaceMember $actor, WorkspaceMember $target): bool
    {
        return $this->outranksOther($actor, $target);
    }

    public function delete(WorkspaceMember $actor, WorkspaceMember $target): bool
    {
        return $this->outranksOther($actor, $target);
    }

    private function outranksOther(WorkspaceMember $actor, WorkspaceMember $target): bool
    {
        return $this->sameWorkspace($actor, $target)
            && ! $actor->is($target)
            && $actor->role->outranks($target->role);
    }

    private function sameWorkspace(WorkspaceMember $actor, WorkspaceMember $target): bool
    {
        return $actor->workspace_id === $target->workspace_id;
    }
}
