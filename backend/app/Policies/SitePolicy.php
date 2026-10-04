<?php

namespace App\Policies;

use App\Enums\WorkspaceRole;
use App\Models\Site;
use App\Models\WorkspaceMember;

/**
 * Sites (and the origins allowed to use their key) are managed by owners and admins.
 * Operators only answer conversations; they never see site keys.
 */
class SitePolicy
{
    public function viewAny(WorkspaceMember $actor): bool
    {
        return $this->manages($actor);
    }

    public function create(WorkspaceMember $actor): bool
    {
        return $this->manages($actor);
    }

    public function update(WorkspaceMember $actor, Site $site): bool
    {
        return $this->manages($actor) && $actor->workspace_id === $site->workspace_id;
    }

    public function delete(WorkspaceMember $actor, Site $site): bool
    {
        return $this->update($actor, $site);
    }

    private function manages(WorkspaceMember $actor): bool
    {
        return $actor->role->outranks(WorkspaceRole::Operator);
    }
}
