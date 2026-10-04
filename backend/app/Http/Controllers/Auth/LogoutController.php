<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\WorkspaceMember;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class LogoutController extends Controller
{
    /** Revoke the token this request was made with. Other devices stay logged in. */
    public function destroy(Request $request): Response
    {
        /** @var WorkspaceMember $member */
        $member = $request->user('panel');

        $member->currentAccessToken()->delete();

        return response()->noContent();
    }
}
