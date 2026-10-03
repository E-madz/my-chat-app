<?php

namespace App\Http\Controllers\Panel;

use App\Http\Controllers\Controller;
use App\Models\WorkspaceMember;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MeController extends Controller
{
    /** The authenticated member; the panel needs its workspace id to subscribe to the right channel. */
    public function show(Request $request): JsonResponse
    {
        /** @var WorkspaceMember $member */
        $member = $request->user('panel');

        return response()->json(['data' => [
            'id' => $member->id,
            'name' => $member->name,
            'role' => $member->role->value,
            'workspace_id' => $member->workspace_id,
        ]]);
    }
}
