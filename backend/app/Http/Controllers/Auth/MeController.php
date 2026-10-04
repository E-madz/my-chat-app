<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Resources\MemberResource;
use App\Models\WorkspaceMember;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class MeController extends Controller
{
    /** The authenticated member; the panel needs its workspace id to subscribe to the right channel. */
    public function show(Request $request): JsonResource
    {
        /** @var WorkspaceMember $member */
        $member = $request->user('panel');

        return MemberResource::make($member);
    }
}
