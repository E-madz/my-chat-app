<?php

namespace Tests\Concerns;

use App\Models\WorkspaceMember;

trait ActsAsPanelMember
{
    /**
     * Headers that authenticate a request as the given member through the panel dev-token guard.
     *
     * @return array<string, string>
     */
    protected function panelHeaders(WorkspaceMember $member): array
    {
        config([
            'chat.panel_dev_token' => 'test-panel-token',
            'chat.panel_dev_member_email' => $member->email,
        ]);

        return ['Authorization' => 'Bearer test-panel-token'];
    }
}
