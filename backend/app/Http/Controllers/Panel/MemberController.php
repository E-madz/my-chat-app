<?php

namespace App\Http\Controllers\Panel;

use App\Enums\WorkspaceRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreMemberRequest;
use App\Http\Requests\UpdateMemberRequest;
use App\Http\Resources\MemberResource;
use App\Models\WorkspaceMember;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class MemberController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', WorkspaceMember::class);

        $members = WorkspaceMember::where('workspace_id', $request->user('panel')->workspace_id)
            ->orderBy('id')
            ->get();

        return MemberResource::collection($members);
    }

    public function store(StoreMemberRequest $request): JsonResponse
    {
        $role = WorkspaceRole::from($request->validated('role'));

        // The request already allowed "may create someone"; this decides for this particular role.
        Gate::authorize('createWithRole', [WorkspaceMember::class, $role]);

        $member = WorkspaceMember::create([
            ...$request->safe()->only(['name', 'email', 'password']),
            'role' => $role,
            // Never taken from the request: a member is always created in the creator's workspace.
            'workspace_id' => $request->user('panel')->workspace_id,
        ]);

        return MemberResource::make($member)->response()->setStatusCode(201);
    }

    public function update(UpdateMemberRequest $request): MemberResource
    {
        $member = $request->target();

        $member->fill($request->validated());
        $passwordChanged = $member->isDirty('password');
        $member->save();

        // A password set by someone else is a reset: whoever was signed in with the old one is not.
        if ($passwordChanged) {
            $member->tokens()->delete();
        }

        return MemberResource::make($member);
    }

    public function destroy(Request $request, string $member): Response
    {
        $target = WorkspaceMember::where('workspace_id', $request->user('panel')->workspace_id)->find($member) ?? abort(404);

        Gate::authorize('delete', $target);

        // Their tokens go with them (WorkspaceMember::booted); their messages stay, unattributed.
        $target->delete();

        return response()->noContent();
    }
}
