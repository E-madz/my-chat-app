<?php

namespace App\Http\Controllers\Widget;

use App\Http\Controllers\Controller;
use App\Http\Requests\StartWidgetSessionRequest;
use App\Models\Site;
use App\Models\Visitor;
use Illuminate\Http\JsonResponse;

class SessionController extends Controller
{
    /**
     * Identify a new visitor. The token in the response is the only time the raw value is
     * ever disclosed; the widget keeps it and presents it as a bearer token afterwards.
     */
    public function store(StartWidgetSessionRequest $request): JsonResponse
    {
        $site = Site::where('site_key', $request->validated('site_key'))->firstOrFail();

        [$visitor, $token] = Visitor::issueFor($site);

        return response()->json([
            'data' => ['visitor_id' => $visitor->id, 'token' => $token],
        ], 201);
    }
}
