<?php

namespace Tests\Concerns;

use App\Models\WorkspaceMember;

trait ActsAsPanelMember
{
    /**
     * Headers that authenticate a request as the given member with a real Sanctum token,
     * so tests exercise the same guard as production.
     *
     * @return array<string, string>
     */
    protected function panelHeaders(WorkspaceMember $member): array
    {
        return ['Authorization' => 'Bearer '.$member->createToken('test')->plainTextToken];
    }
}
