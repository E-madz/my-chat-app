<?php

use App\Models\Visitor;
use App\Models\WorkspaceMember;
use Illuminate\Support\Facades\Broadcast;

// The operator panel listens to every message of its workspace.
Broadcast::channel(
    'workspace.{workspaceId}',
    fn ($user, string $workspaceId) => $user instanceof WorkspaceMember
        && $user->workspace_id === (int) $workspaceId,
    ['guards' => ['panel']],
);

// The widget listens to messages addressed to its visitor.
Broadcast::channel(
    'visitor.{visitorId}',
    fn ($user, string $visitorId) => $user instanceof Visitor
        && $user->id === (int) $visitorId,
    ['guards' => ['widget']],
);
