<?php

namespace App\Http\Controllers\Widget;

use App\Actions\SendMessage;
use App\Http\Controllers\Controller;
use App\Http\Requests\SendMessageRequest;
use App\Http\Resources\VisitorMessageResource;
use App\Models\Visitor;
use Illuminate\Http\JsonResponse;

class MessageController extends Controller
{
    public function store(SendMessageRequest $request, SendMessage $sendMessage): JsonResponse
    {
        /** @var Visitor $visitor */
        $visitor = $request->user('widget');

        $message = $sendMessage->fromVisitor($visitor, $request->validated('body'));

        return VisitorMessageResource::make($message)->response()->setStatusCode(201);
    }
}
