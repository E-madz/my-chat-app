<?php

namespace App\Http\Controllers\Widget;

use App\Actions\ConversationLifecycle;
use App\Http\Controllers\Controller;
use App\Http\Requests\MarkReadRequest;
use App\Http\Resources\VisitorConversationStateResource;
use App\Http\Resources\VisitorMessageResource;
use App\Http\Resources\VisitorProfileResource;
use App\Models\Visitor;
use App\Queries\MessageWindow;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ConversationController extends Controller
{
    /**
     * The visitor's open conversation with its latest messages, so a reload resumes the chat,
     * plus the visitor's own profile and the (public) realtime settings the widget connects with.
     */
    public function show(Request $request): JsonResponse
    {
        /** @var Visitor $visitor */
        $visitor = $request->user('widget');

        $conversation = $visitor->activeConversation();

        $page = $conversation ? MessageWindow::fetch($conversation, null, null) : null;

        return response()->json(['data' => [
            'conversation_id' => $conversation?->id,
            'status' => $conversation?->status->value,
            'team_read_seq' => $conversation?->team_read_seq ?? 0,
            'visitor_read_seq' => $conversation?->visitor_read_seq ?? 0,
            'messages' => $page ? VisitorMessageResource::collection($page['messages'])->resolve() : [],
            'has_more_before' => $page['meta']['has_more_before'] ?? false,
            'last_seq' => $conversation?->last_seq ?? 0,
            'visitor' => VisitorProfileResource::make($visitor)->resolve(),
            'realtime' => config('chat.realtime'),
        ]]);
    }

    /** The visitor has seen the team's messages up to `seq` (their window is open on them). */
    public function read(MarkReadRequest $request, ConversationLifecycle $lifecycle): JsonResponse
    {
        $conversation = $lifecycle->readByVisitor($request->user('widget'), $request->integer('seq'));

        return response()->json(['data' => $conversation ? VisitorConversationStateResource::make($conversation)->resolve() : null]);
    }
}
