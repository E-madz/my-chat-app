<?php

namespace App\Http\Controllers\Panel;

use App\Actions\ConversationLifecycle;
use App\Enums\ConversationStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\ListConversationsRequest;
use App\Http\Requests\MarkReadRequest;
use App\Http\Resources\ConversationResource;
use App\Models\Conversation;
use App\Models\WorkspaceMember;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

class ConversationController extends Controller
{
    /** `?status=open|pending|closed|active` filters; without it every conversation is listed. */
    public function index(ListConversationsRequest $request): AnonymousResourceCollection
    {
        /** @var WorkspaceMember $member */
        $member = $request->user('panel');

        $status = $request->validated('status');

        $conversations = Conversation::where('workspace_id', $member->workspace_id)
            ->when($status === 'active', fn ($q) => $q->whereIn('status', ConversationStatus::active()))
            ->when($status !== null && $status !== 'active', fn ($q) => $q->where('status', $status))
            ->with(['visitor', 'site', 'latestMessage.workspaceMember'])
            ->withUnreadCount()
            ->orderByDesc('last_message_at')
            ->orderByDesc('id')
            ->paginate(30);

        return ConversationResource::collection($conversations);
    }

    public function close(Request $request, string $conversation, ConversationLifecycle $lifecycle): ConversationResource
    {
        $conversation = $this->findForMember($request, $conversation);
        Gate::authorize('manage', $conversation);

        return $this->respond($lifecycle->close($conversation, $request->user('panel')));
    }

    public function reopen(Request $request, string $conversation, ConversationLifecycle $lifecycle): ConversationResource
    {
        $conversation = $this->findForMember($request, $conversation);
        Gate::authorize('manage', $conversation);

        return $this->respond($lifecycle->reopen($conversation));
    }

    /** The team has read up to `seq`. Monotonic: reading an older point never un-reads. */
    public function read(Request $request, string $conversation, ConversationLifecycle $lifecycle): ConversationResource
    {
        // Look up first: an unknown or foreign id is a 404 before the body is judged.
        $conversation = $this->findForMember($request, $conversation);
        Gate::authorize('manage', $conversation);
        $request->validate(MarkReadRequest::rulesFor());

        return $this->respond($lifecycle->readByTeam($conversation, $request->integer('seq')));
    }

    private function respond(Conversation $conversation): ConversationResource
    {
        return ConversationResource::make($conversation->load(['visitor', 'site', 'latestMessage.workspaceMember']));
    }

    /** Another workspace's conversation is indistinguishable from a missing one: 404, never 403. */
    private function findForMember(Request $request, string $id): Conversation
    {
        return Conversation::where('workspace_id', $request->user('panel')->workspace_id)->findOrFail($id);
    }
}
