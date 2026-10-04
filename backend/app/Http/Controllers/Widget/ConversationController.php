<?php

namespace App\Http\Controllers\Widget;

use App\Enums\ConversationStatus;
use App\Http\Controllers\Controller;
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

        $conversation = $visitor->conversations()
            ->where('status', ConversationStatus::Open)
            ->latest('id')
            ->first();

        $page = $conversation ? MessageWindow::fetch($conversation, null, null) : null;

        return response()->json(['data' => [
            'conversation_id' => $conversation?->id,
            'messages' => $page ? VisitorMessageResource::collection($page['messages'])->resolve() : [],
            'has_more_before' => $page['meta']['has_more_before'] ?? false,
            'last_seq' => $conversation?->last_seq ?? 0,
            'visitor' => VisitorProfileResource::make($visitor)->resolve(),
            'realtime' => config('chat.realtime'),
        ]]);
    }
}
