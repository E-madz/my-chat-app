<?php

namespace App\Http\Controllers\Widget;

use App\Actions\SendMessage;
use App\Enums\ConversationStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\ListMessagesRequest;
use App\Http\Requests\SendMessageRequest;
use App\Http\Resources\VisitorMessageResource;
use App\Models\Visitor;
use App\Queries\MessageWindow;
use Illuminate\Http\JsonResponse;

class MessageController extends Controller
{
    /**
     * Send a message. 201 when it was stored; 200 with the original when this was a retry of a
     * message that had already been stored (same client_message_id).
     */
    public function store(SendMessageRequest $request, SendMessage $sendMessage): JsonResponse
    {
        /** @var Visitor $visitor */
        $visitor = $request->user('widget');

        $sent = $sendMessage->fromVisitor($visitor, $request->validated('body'), $request->validated('client_message_id'));

        return VisitorMessageResource::make($sent->message)->response()->setStatusCode($sent->created ? 201 : 200);
    }

    /** A window onto the visitor's own conversation: earlier messages, or the ones missed while offline. */
    public function index(ListMessagesRequest $request): JsonResponse
    {
        /** @var Visitor $visitor */
        $visitor = $request->user('widget');

        $conversation = $visitor->conversations()->where('status', ConversationStatus::Open)->latest('id')->first();

        if ($conversation === null) {
            return response()->json(['data' => [], 'meta' => ['has_more_before' => false, 'last_seq' => 0]]);
        }

        $page = MessageWindow::fetch(
            $conversation,
            $request->integer('before_seq') ?: null,
            $request->has('after_seq') ? $request->integer('after_seq') : null,
            $request->integer('limit', MessageWindow::DEFAULT_LIMIT),
        );

        return response()->json([
            'data' => VisitorMessageResource::collection($page['messages'])->resolve(),
            'meta' => $page['meta'],
        ]);
    }
}
