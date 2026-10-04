<?php

namespace App\Http\Middleware;

use App\Models\WorkspaceMember;
use App\Tenancy\CurrentWorkspace;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Confines the rest of an authenticated panel request to the member's workspace.
 * Must run after `auth:panel`.
 */
class SetCurrentWorkspace
{
    public function __construct(private CurrentWorkspace $current) {}

    public function handle(Request $request, Closure $next): Response
    {
        /** @var WorkspaceMember $member */
        $member = $request->user('panel');

        return $this->current->runAs($member->workspace_id, fn () => $next($request));
    }
}
