<?php

namespace App\Http\Controllers\Panel;

use App\Actions\SendMessage;
use App\Http\Controllers\Controller;
use App\Http\Requests\ListMessagesRequest;
use App\Http\Requests\StoreReplyRequest;
use App\Http\Resources\MessageResource;
use App\Models\Conversation;
use App\Models\WorkspaceMember;
use App\Queries\MessageWindow;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class MessageController extends Controller
{
    /** A window onto the conversation's history; see MessageWindow for the cursors. */
    public function index(ListMessagesRequest $request, string $conversation): JsonResponse
    {
        $conversation = $this->findForMember($request, $conversation);
        Gate::authorize('view', $conversation);

        $page = MessageWindow::fetch(
            $conversation,
            $request->integer('before_seq') ?: null,
            $request->has('after_seq') ? $request->integer('after_seq') : null,
            $request->integer('limit', MessageWindow::DEFAULT_LIMIT),
            ['workspaceMember'],
        );

        return response()->json([
            'data' => MessageResource::collection($page['messages'])->resolve(),
            'meta' => $page['meta'],
        ]);
    }

    /** 201 when stored; 200 with the original message when this was a retry (same client_message_id). */
    public function store(StoreReplyRequest $request, SendMessage $sendMessage): JsonResponse
    {
        $sent = $sendMessage->fromMember(
            $request->user('panel'),
            $request->conversation(),
            $request->validated('body'),
            $request->validated('client_message_id'),
        );

        return MessageResource::make($sent->message)->response()->setStatusCode($sent->created ? 201 : 200);
    }

    /**
     * Tenant isolation, belt and braces: the global WorkspaceScope already confines this query, and
     * the explicit constraint keeps it correct even if the scope is ever lifted. Another workspace's
     * conversation is indistinguishable from a missing one (404, not 403); the policy then decides
     * what a member of the right workspace may do.
     */
    private function findForMember(Request $request, string $id): Conversation
    {
        /** @var WorkspaceMember $member */
        $member = $request->user('panel');

        return Conversation::where('workspace_id', $member->workspace_id)->findOrFail($id);
    }
}
