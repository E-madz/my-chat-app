<?php

namespace App\Http\Controllers\Panel;

use App\Http\Controllers\Controller;
use App\Http\Resources\ConversationResource;
use App\Models\Conversation;
use App\Models\WorkspaceMember;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ConversationController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        /** @var WorkspaceMember $member */
        $member = $request->user('panel');

        $conversations = Conversation::where('workspace_id', $member->workspace_id)
            ->with(['visitor', 'site', 'latestMessage.workspaceMember'])
            ->orderByDesc('last_message_at')
            ->orderByDesc('id')
            ->paginate(30);

        return ConversationResource::collection($conversations);
    }
}
