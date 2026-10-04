<?php

namespace App\Http\Controllers\Widget;

use App\Enums\ConversationStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\VisitorMessageResource;
use App\Http\Resources\VisitorProfileResource;
use App\Models\Message;
use App\Models\Visitor;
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

        $messages = $conversation
            ? Message::where('conversation_id', $conversation->id)->latest('id')->limit(50)->get()->reverse()->values()
            : collect();

        return response()->json(['data' => [
            'conversation_id' => $conversation?->id,
            'messages' => VisitorMessageResource::collection($messages)->resolve(),
            'visitor' => VisitorProfileResource::make($visitor)->resolve(),
            'realtime' => config('chat.realtime'),
        ]]);
    }
}
