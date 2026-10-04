<?php

namespace App\Http\Controllers\Panel;

use App\Actions\SendMessage;
use App\Http\Controllers\Controller;
use App\Http\Requests\SendMessageRequest;
use App\Http\Resources\MessageResource;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\WorkspaceMember;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

class MessageController extends Controller
{
    public function index(Request $request, string $conversation): AnonymousResourceCollection
    {
        $conversation = $this->findForMember($request, $conversation);
        Gate::authorize('view', $conversation);

        $messages = Message::where('conversation_id', $conversation->id)
            ->with('workspaceMember')
            ->latest('id')
            ->limit(50)
            ->get()
            ->reverse()
            ->values();

        return MessageResource::collection($messages);
    }

    public function store(SendMessageRequest $request, SendMessage $sendMessage, string $conversation): JsonResponse
    {
        $conversation = $this->findForMember($request, $conversation);
        Gate::authorize('reply', $conversation);

        $message = $sendMessage->fromMember($request->user('panel'), $conversation, $request->validated('body'));

        return MessageResource::make($message)->response()->setStatusCode(201);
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
